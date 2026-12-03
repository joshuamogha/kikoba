<?php

use App\Jobs\DeliverSms;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

function registration(array $overrides = []): array
{
    return [
        'name' => 'Asha Juma', 'phone_number' => '0712345678', 'password' => 'Siri-Kali-2026', 'password_confirmation' => 'Siri-Kali-2026',
        'device_name' => 'Pixel 8', ...$overrides,
    ];
}

test('registering creates the account, texts a code in English and gives a token', function () {
    Queue::fake();

    $response = $this->postJson(route('api.v1.auth.register'), registration())->assertCreated();

    $response->assertJsonPath('data.user.phone', '255712345678')->assertJsonPath('data.user.phone_verified', false);
    expect($response->json('data.token'))->toBeString()
        ->and(User::query()->sole()->tokens()->count())->toBe(1)
        ->and(PhoneVerificationCode::query()->count())->toBe(1)
        ->and(SmsMessage::query()->sole()->message)->toContain('code')->toContain('******');
    Queue::assertPushed(DeliverSms::class, fn (DeliverSms $job) => str_contains($job->message, 'Do not share it with anyone'));
});

test('registration problems are answered in English', function () {
    $this->postJson(route('api.v1.auth.register'), registration(['phone_number' => '12345', 'name' => '']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['phone_number', 'name'])
        ->assertJsonPath('errors.phone_number.0', 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.')
        ->assertJsonPath('errors.name.0', 'The name field is required.');

    User::factory()->create(['phone_number' => '255712345678']);
    $this->postJson(route('api.v1.auth.register'), registration())->assertJsonPath('errors.phone_number.0', 'The phone number has already been taken.');
});

test('a person signs in with a phone number written any way, or with an email', function () {
    $user = User::factory()->create(['phone_number' => '255712345678', 'email' => 'asha@example.com', 'password' => 'Siri-Kali-2026']);

    foreach (['0712345678', '+255 712 345 678', 'ASHA@example.com'] as $login) {
        $this->postJson(route('api.v1.auth.login'), ['login' => $login, 'password' => 'Siri-Kali-2026', 'device_name' => 'Pixel 8'])
            ->assertOk()->assertJsonPath('data.user.id', $user->id);
    }

    expect($user->tokens()->count())->toBe(3)->and($user->refresh()->last_login_at)->not->toBeNull();
});

test('a wrong password or an inactive account is refused in English, and five wrong tries lock the login', function () {
    $user = User::factory()->create(['phone_number' => '255712345678', 'password' => 'Siri-Kali-2026']);
    $attempt = fn (string $password) => $this->postJson(route('api.v1.auth.login'), ['login' => '0712345678', 'password' => $password, 'device_name' => 'Pixel 8']);

    $attempt('wrong')->assertUnprocessable()->assertJsonPath('errors.login.0', 'These credentials do not match our records.');

    $user->forceFill(['is_active' => false])->save();
    $attempt('Siri-Kali-2026')->assertUnprocessable()->assertJsonPath('errors.login.0', 'Your account is inactive. Please contact support.');
    expect($user->tokens()->count())->toBe(0);

    $user->forceFill(['is_active' => true])->save();
    foreach (range(1, 4) as $ignored) {
        $attempt('wrong');
    }
    $attempt('Siri-Kali-2026')->assertUnprocessable()->assertJsonPath('errors.login.0', fn (string $message) => str_starts_with($message, 'Too many login attempts'));
});

test('until the phone is verified the token can only verify it', function () {
    Queue::fake();
    $token = $this->postJson(route('api.v1.auth.register'), registration())->json('data.token');
    $headers = ['Authorization' => "Bearer {$token}"];

    $this->getJson(route('api.v1.me.show'), $headers)->assertOk()->assertJsonPath('data.phone_verified', false);
    $this->patchJson(route('api.v1.me.update'), ['name' => 'Asha'], $headers)
        ->assertForbidden()->assertJsonPath('code', 'phone_not_verified')->assertJsonPath('message', 'Verify your phone number first.');

    PhoneVerificationCode::query()->update(['code_hash' => Hash::make('123456')]);

    $this->postJson(route('api.v1.auth.phone.verify'), ['code' => '111111'], $headers)
        ->assertUnprocessable()->assertJsonPath('errors.code.0', 'That code is not right. You have 1 try left.');
    $this->postJson(route('api.v1.auth.phone.verify'), ['code' => '123456'], $headers)
        ->assertOk()->assertJsonPath('message', 'Your phone number is verified.')->assertJsonPath('data.phone_verified', true);

    $this->patchJson(route('api.v1.me.update'), ['name' => 'Asha J'], $headers)->assertOk();
    expect(User::query()->sole()->name)->toBe('Asha J');
});

test('a new code can be asked for, with the same waiting time as the website', function () {
    Queue::fake();
    $user = User::factory()->unverifiedPhone()->create();
    $this->actingAs($user, 'sanctum');

    $this->postJson(route('api.v1.auth.phone.resend'))->assertOk()->assertJsonPath('message', "We are sending a new code to {$user->phone_number}.");
    $this->postJson(route('api.v1.auth.phone.resend'))->assertUnprocessable()
        ->assertJsonPath('errors.code.0', fn (string $message) => str_starts_with($message, 'Please wait'));

    expect(SmsMessage::query()->where('purpose', 'phone_verification')->count())->toBe(1);
});

test('signing out removes only that phone\'s token', function () {
    $user = User::factory()->create();
    $first = $user->createToken('one')->plainTextToken;
    $user->createToken('two');

    $this->postJson(route('api.v1.auth.logout'), [], ['Authorization' => "Bearer {$first}"])->assertOk()->assertJsonPath('message', 'You have been signed out.');

    expect($user->tokens()->pluck('name')->all())->toBe(['two']);
});

test('changing the password signs out the other phones', function () {
    $user = User::factory()->create(['password' => 'Siri-Kali-2026']);
    $user->createToken('old phone');
    $current = $user->createToken('this phone')->plainTextToken;
    $headers = ['Authorization' => "Bearer {$current}"];

    $this->postJson(route('api.v1.me.password'), ['current_password' => 'wrong', 'password' => 'Siri-Mpya-2027', 'password_confirmation' => 'Siri-Mpya-2027'], $headers)
        ->assertUnprocessable()->assertJsonPath('errors.current_password.0', 'The current password is not correct.');

    $this->postJson(route('api.v1.me.password'), ['current_password' => 'Siri-Kali-2026', 'password' => 'Siri-Mpya-2027', 'password_confirmation' => 'Siri-Mpya-2027'], $headers)
        ->assertOk()->assertJsonPath('message', 'Your password has been changed.');

    expect($user->tokens()->pluck('name')->all())->toBe(['this phone'])
        ->and(Hash::check('Siri-Mpya-2027', $user->refresh()->password))->toBeTrue();
});

test('a reset link goes only to a verified email and the answer never says whether an account matched', function () {
    Password::shouldReceive('sendResetLink')->once()->with(['email' => 'asha@example.com'])->andReturn(Password::RESET_LINK_SENT);
    User::factory()->create(['email' => 'asha@example.com', 'phone_number' => '255712345678']);
    User::factory()->unverified()->create(['email' => 'neema@example.com', 'phone_number' => '255713000000']);

    foreach (['0712345678', '0713000000', '0799999999'] as $login) {
        $this->postJson(route('api.v1.auth.password.forgot'), ['login' => $login])
            ->assertOk()->assertJsonPath('message', 'If an account matches and has a verified email address, a password reset link has been sent to it.');
    }
});

test('a request without a token is answered in English', function () {
    $this->getJson(route('api.v1.me.show'))->assertUnauthorized()->assertJsonPath('message', 'Please sign in to your account.')->assertJsonPath('code', 'unauthenticated');
    $this->getJson('/api/v1/unknown')->assertNotFound()->assertJsonPath('message', 'We could not find what you were looking for.');
});
