<?php

use App\Jobs\DeliverSms;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

test('a platform admin can verify a user\'s phone number, which discards waiting codes and is logged', function () {
    Log::spy();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverifiedPhone()->create(['name' => 'Asha Juma']);
    PhoneVerificationCode::query()->create(['user_id' => $user->id, 'phone_number' => $user->phone_number, 'code_hash' => 'x', 'expires_at' => now()->addMinutes(10)]);

    $this->actingAs($admin)->patchJson(route('users.verify-phone', $user))
        ->assertOk()->assertJsonPath('message', 'The phone number of Asha Juma is now verified.');

    expect($user->refresh()->hasVerifiedPhone())->toBeTrue()
        ->and(PhoneVerificationCode::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->withArgs(fn (string $message) => str_contains($message, "user {$user->id}") && str_contains($message, "platform admin {$admin->id}"))->once();

    $this->patchJson(route('users.verify-phone', $user))->assertOk()->assertJsonPath('message', 'The phone number of Asha Juma is already verified.');
});

test('a platform admin can send a new code to a user whose phone is not verified', function () {
    Queue::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->unverifiedPhone()->create();

    $this->actingAs($admin)->postJson(route('users.resend-phone-code', $user))
        ->assertOk()->assertJsonPath('message', "A new code is being sent to {$user->phone_number}.");

    expect(PhoneVerificationCode::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(SmsMessage::query()->where('purpose', 'phone_verification')->count())->toBe(1);
    Queue::assertPushed(DeliverSms::class);

    // The usual waiting time between codes applies.
    $this->postJson(route('users.resend-phone-code', $user))->assertUnprocessable();
    expect(SmsMessage::query()->where('purpose', 'phone_verification')->count())->toBe(1);
});

test('no code is sent to a user whose phone is already verified', function () {
    Queue::fake();
    $admin = User::factory()->platformAdmin()->create();
    $user = User::factory()->create();

    $this->actingAs($admin)->postJson(route('users.resend-phone-code', $user))->assertOk()->assertJsonPath('message', "The phone number of {$user->name} is already verified.");

    Queue::assertNothingPushed();
});

test('only platform admins can verify a phone or send a code', function () {
    $user = User::factory()->unverifiedPhone()->create();

    $this->patchJson(route('users.verify-phone', $user))->assertUnauthorized();
    $this->actingAs(User::factory()->create())->patchJson(route('users.verify-phone', $user))->assertForbidden();
    $this->postJson(route('users.resend-phone-code', $user))->assertForbidden();

    expect($user->refresh()->hasVerifiedPhone())->toBeFalse();
});

test('the users list marks which users have a phone that can be verified', function () {
    $admin = User::factory()->platformAdmin()->create(['name' => 'Admin Person']);
    User::factory()->unverifiedPhone()->create(['name' => 'Unverified Una']);

    $users = collect($this->actingAs($admin)->getJson(route('users.index'))->assertOk()->json('data'))->keyBy('name');

    expect($users['Unverified Una']['can_verify_phone'])->toBeTrue()->and($users['Admin Person']['can_verify_phone'])->toBeFalse();
});
