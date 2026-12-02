<?php

use App\Models\UserManagement\User;
use App\Notifications\QueuedResetPassword;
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

test('the Users page offers the button only for emails that are not verified', function () {
    $admin = User::factory()->platformAdmin()->create(['name' => 'Admin Person']);
    User::factory()->unverified()->create(['name' => 'Unverified Una']);
    User::factory()->withoutEmail()->create(['name' => 'Nomail Nina']);

    $page = $this->actingAs($admin)->get(route('users.index'))->assertOk();

    expect(substr_count($page->getContent(), 'Verify email</button>'))->toBe(1);
    $page->assertSee('Unverified Una');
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
