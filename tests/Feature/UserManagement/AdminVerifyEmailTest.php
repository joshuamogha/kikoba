<?php

use App\Models\UserManagement\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('a platform admin can verify a user\'s email, and it is logged', function () {
    Log::spy();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverified()->create(['name' => 'Asha Juma']);

    $this->actingAs($admin)->from(route('users.index'))->patch(route('users.verify-email', $user))
        ->assertRedirect(route('users.index'))->assertSessionHas('status', 'The email of Asha Juma is now verified.');

    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();
    Log::shouldHaveReceived('info')->withArgs(fn (string $message) => str_contains($message, "user {$user->id}") && str_contains($message, "platform admin {$admin->id}"))->once();
});

test('only platform admins can verify an email', function () {
    $user = User::factory()->unverified()->create();

    $this->patch(route('users.verify-email', $user))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->patch(route('users.verify-email', $user))->assertForbidden();

    // A leader of a group is not a platform admin.
    $chair = User::factory()->create();
    createGroupFor($chair);
    $this->actingAs($chair)->patch(route('users.verify-email', $user))->assertForbidden();

    expect($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('a user without an email, or with a verified one, is left alone', function () {
    $admin = User::factory()->platformAdmin()->create();
    $none = User::factory()->withoutEmail()->create(['name' => 'Neema']);
    $verified = User::factory()->create();
    $verifiedAt = $verified->email_verified_at;

    $this->actingAs($admin)->patch(route('users.verify-email', $none))->assertSessionHas('error', 'Neema has no email address to verify.');
    $this->patch(route('users.verify-email', $verified))->assertSessionHas('status');

    expect($none->refresh()->email_verified_at)->toBeNull()->and($verified->refresh()->email_verified_at->equalTo($verifiedAt))->toBeTrue();
});

test('the users list marks which users can have their email verified', function () {
    $admin = User::factory()->platformAdmin()->create(['name' => 'Admin Person']);
    User::factory()->unverified()->create(['name' => 'Unverified Una']);
    User::factory()->withoutEmail()->create(['name' => 'Nomail Nina']);

    $users = collect($this->actingAs($admin)->getJson(route('users.index'))->assertOk()->json('data'))->keyBy('name');

    expect($users['Unverified Una']['can_verify_email'])->toBeTrue()
        ->and($users['Nomail Nina']['can_verify_email'])->toBeFalse()
        ->and($users['Admin Person']['can_verify_email'])->toBeFalse();
});

test('after verifying, the user can be sent a password reset link by email', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverified()->create(['phone_number' => '0712345678']);

    $this->post(route('password.email'), ['login' => '0712345678']);
    Notification::assertNothingSent();

    $this->actingAs($admin)->patch(route('users.verify-email', $user));
    auth()->logout();
    $this->post(route('password.email'), ['login' => '0712345678']);

    Notification::assertSentTo($user, QueuedResetPassword::class);
});

test('a platform admin can send a new verification link, which goes through the queue', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverified()->create(['email' => 'asha@example.com']);

    $this->actingAs($admin)->post(route('users.resend-verification', $user))
        ->assertSessionHas('status', 'A new verification link is being sent to asha@example.com.');

    Notification::assertSentTo($user, QueuedVerifyEmail::class);
    expect(new QueuedVerifyEmail)->toBeInstanceOf(ShouldQueue::class)->and($user->refresh()->hasVerifiedEmail())->toBeFalse();
});

test('no link is sent to someone without an email or with one already verified', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->post(route('users.resend-verification', User::factory()->withoutEmail()->create(['name' => 'Neema'])))
        ->assertSessionHas('error', 'Neema has no email address to verify.');
    $this->post(route('users.resend-verification', User::factory()->create()))->assertSessionHas('status');

    Notification::assertNothingSent();
});

test('only platform admins can send the link', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $this->post(route('users.resend-verification', $user))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->post(route('users.resend-verification', $user))->assertForbidden();

    Notification::assertNothingSent();
});

test('the link can be sent only six times a minute', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverified()->create();

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($admin)->post(route('users.resend-verification', $user));
    }

    $this->post(route('users.resend-verification', $user))->assertStatus(429);
});

test('the Users screen verifies and resends over JSON, and is told when there is nothing to do', function () {
    Notification::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverified()->create(['name' => 'Asha Juma', 'email' => 'asha@example.com']);

    $this->actingAs($admin)->postJson(route('users.resend-verification', $user))
        ->assertOk()->assertJsonPath('message', 'A new verification link is being sent to asha@example.com.');
    Notification::assertSentTo($user, QueuedVerifyEmail::class);

    $this->patchJson(route('users.verify-email', $user))->assertOk()->assertJsonPath('message', 'The email of Asha Juma is now verified.');
    expect($user->refresh()->hasVerifiedEmail())->toBeTrue();

    $this->patchJson(route('users.verify-email', User::factory()->withoutEmail()->create(['name' => 'Neema'])))
        ->assertUnprocessable()->assertJsonPath('message', 'Neema has no email address to verify.');
});
