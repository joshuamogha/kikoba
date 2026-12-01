<?php

use App\Actions\SmsManagement\SendSms;
use App\Jobs\DeliverSms;
use App\Models\SmsManagement\SmsMessage;
use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use App\Notifications\QueuedResetPassword;
use App\Notifications\QueuedVerifyEmail;
use App\Support\Sms\SmsResult;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

function signUp(array $overrides = []): TestResponse
{
    return test()->post(route('register'), [
        'name' => 'Amina Juma', 'phone_number' => '0712 345 678', 'email' => '', 'password' => 'password123', 'password_confirmation' => 'password123',
        ...$overrides,
    ]);
}

test('an account can be created with only a phone number, and a code is texted to it', function () {
    $sms = fakeSms();

    signUp()->assertRedirect(route('phone.verification.notice'));
    $user = User::query()->sole();

    expect($user)->email->toBeNull()->phone_number->toBe('255712345678')
        ->and($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe('255712345678')
        ->and($sms->sent[0]['message'])->toMatch('/code: \d{6}\./')
        ->and(strlen($sms->sent[0]['message']))->toBeLessThan(160);

    $this->assertAuthenticatedAs($user);
});

test('the code page reminds the person that an email helps recover a forgotten password', function () {
    fakeSms();
    signUp();

    $this->get(route('phone.verification.notice'))->assertOk()
        ->assertSee('255712345678')
        ->assertSee('Add an email address.')
        ->assertSee('recover a forgotten password');
});

test('the right code verifies the phone and opens the app', function () {
    $sms = fakeSms();
    signUp();
    $user = User::query()->sole();

    $this->get(route('dashboard'))->assertRedirect(route('phone.verification.notice'));

    $this->post(route('phone.verification.verify'), ['code' => $sms->lastCode()])->assertRedirect(route('dashboard'));

    expect($user->refresh()->hasVerifiedPhone())->toBeTrue();
    $this->get(route('dashboard'))->assertOk()->assertSee('Add an email address');
});

test('the code is stored hashed, the SMS record never holds it, and a used code cannot be used again', function () {
    $sms = fakeSms();
    signUp();
    $code = $sms->lastCode();

    expect(PhoneVerificationCode::query()->sole()->code_hash)->not->toContain($code)->and(Hash::check($code, PhoneVerificationCode::query()->sole()->code_hash))->toBeTrue()
        ->and(SmsMessage::query()->sole()->message)->not->toContain($code);

    $this->post(route('phone.verification.verify'), ['code' => $code])->assertRedirect(route('dashboard'));
    $this->post(route('phone.verification.verify'), ['code' => $code])->assertRedirect(route('dashboard'));

    expect(PhoneVerificationCode::query()->sole()->used_at)->not->toBeNull();
});

test('only two wrong tries are allowed, then the code is useless even if it is right', function () {
    $user = User::factory()->unverifiedPhone()->create();
    PhoneVerificationCode::factory()->for($user)->create();
    $this->actingAs($user);

    $this->post(route('phone.verification.verify'), ['code' => '000000'])->assertSessionHasErrors(['code' => 'That code is not right. You have 1 try left.']);
    $this->post(route('phone.verification.verify'), ['code' => '111111'])->assertSessionHasErrors(['code' => 'That code is not right. Ask for a new code.']);
    $this->post(route('phone.verification.verify'), ['code' => '123456'])->assertSessionHasErrors(['code' => 'Too many wrong tries. Ask for a new code.']);

    expect($user->refresh()->hasVerifiedPhone())->toBeFalse()
        ->and(PhoneVerificationCode::MAX_ATTEMPTS)->toBe(2)
        ->and(PhoneVerificationCode::query()->sole()->attempts)->toBe(2);
});

test('a malformed or expired code is refused', function () {
    $user = User::factory()->unverifiedPhone()->create();
    PhoneVerificationCode::factory()->for($user)->create();
    $this->actingAs($user);

    $this->post(route('phone.verification.verify'), ['code' => '12'])->assertSessionHasErrors('code');

    PhoneVerificationCode::query()->update(['expires_at' => now()->subMinute()]);
    $this->post(route('phone.verification.verify'), ['code' => '123456'])->assertSessionHasErrors(['code' => 'This code has expired. Ask for a new one.']);

    expect($user->refresh()->hasVerifiedPhone())->toBeFalse();
});

test('the SMS is sent by the queue, in an encrypted job, and nothing goes out until a worker runs it', function () {
    Queue::fake();
    $sms = fakeSms();

    signUp()->assertRedirect(route('phone.verification.notice'));

    Queue::assertPushed(DeliverSms::class, 1);
    expect($sms->sent)->toBe([])
        ->and(PhoneVerificationCode::query()->count())->toBe(1)
        ->and(SmsMessage::query()->sole())->status->toBe('queued')->provider_message_id->toBeNull()
        ->and(class_implements(DeliverSms::class))->toContain(ShouldBeEncrypted::class, ShouldQueue::class)
        ->and((new DeliverSms(1, 'x'))->tries)->toBe(1);

    $this->get(route('phone.verification.notice'))->assertOk()->assertSee('We are sending')->assertDontSee('Press Send a new code');
});

test('running the job sends the code once, even if it runs twice', function () {
    $sms = fakeSms();
    Queue::fake();
    signUp();
    $record = SmsMessage::query()->sole();
    $message = 'Test code: 654321. It is valid for 10 minutes.';

    (new DeliverSms($record->id, $message))->handle(app(SendSms::class));
    (new DeliverSms($record->id, $message))->handle(app(SendSms::class));

    expect($sms->sent)->toHaveCount(1)->and($record->refresh())->status->toBe('queued')->provider_message_id->toBe('SMS-TEST-1');
});

test('a gateway failure in the queue is shown on the verification page with a way to try again', function () {
    $sms = fakeSms();
    $sms->answer = SmsResult::failed('BALANCE', 'Not enough SMS balance');

    signUp();

    expect(SmsMessage::query()->sole())->status->toBe('failed')->failure_reason->toBe('Not enough SMS balance');
    $this->get(route('phone.verification.notice'))->assertSee('We could not send the code right now.')->assertSee('Send a new code')->assertDontSee('Not enough SMS balance');

    // A failed send does not use up the resend allowance, so the person can try again at once.
    $sms->answer = null;
    $this->post(route('phone.verification.resend'))->assertSessionHasNoErrors();
    expect($sms->sent)->toHaveCount(2);
    $this->get(route('phone.verification.notice'))->assertDontSee('We could not send the code');
});

test('a job that crashes marks its message failed instead of leaving it queued', function () {
    $record = SmsMessage::factory()->create(['provider_message_id' => null]);

    (new DeliverSms($record->id, 'x'))->failed(new RuntimeException('boom'));

    expect($record->refresh())->status->toBe('failed')->failure_code->toBe('JOB');
});

test('a new code replaces the old one, but not within a minute, and only five an hour', function () {
    $sms = fakeSms();
    signUp();
    $first = $sms->lastCode();

    $this->post(route('phone.verification.resend'))->assertSessionHasErrors('code');
    expect($sms->sent)->toHaveCount(1);

    foreach (range(1, 4) as $attempt) {
        $this->travel(61)->seconds();
        $this->post(route('phone.verification.resend'))->assertSessionHasNoErrors();
    }

    $this->travel(61)->seconds();
    $this->post(route('phone.verification.resend'))->assertSessionHasErrors(['code' => 'Too many codes were sent. Please try again in an hour.']);

    expect($sms->sent)->toHaveCount(5)->and(PhoneVerificationCode::query()->count())->toBe(1);
    $this->post(route('phone.verification.verify'), ['code' => $first])->assertSessionHasErrors('code');
});

test('a rejected number is explained without the gateway message and keeps the account', function () {
    $sms = fakeSms();
    $sms->answer = SmsResult::failed('INVALID', 'Secret gateway detail');

    signUp();

    $this->get(route('phone.verification.notice'))->assertSee('cannot receive SMS')->assertDontSee('Secret gateway detail');
    expect(User::query()->count())->toBe(1);
});

test('a mistyped number can be corrected before it is verified, and not afterwards', function () {
    $sms = fakeSms();
    signUp();
    $oldCode = $sms->lastCode();
    $this->travel(61)->seconds();

    $this->post(route('phone.verification.number'), ['phone_number' => '+255 765 000 111'])->assertSessionHasNoErrors();

    expect(User::query()->sole()->phone_number)->toBe('255765000111')->and(end($sms->sent)['to'])->toBe('255765000111');
    $this->post(route('phone.verification.verify'), ['code' => $oldCode])->assertSessionHasErrors('code');
    $this->post(route('phone.verification.verify'), ['code' => $sms->lastCode()])->assertRedirect(route('dashboard'));

    $this->post(route('phone.verification.number'), ['phone_number' => '0765000222'])->assertForbidden();
});

test('a number cannot be changed to a taken or invalid one', function () {
    User::factory()->create(['phone_number' => '0765000111']);
    $user = User::factory()->unverifiedPhone()->create();

    $this->actingAs($user)->post(route('phone.verification.number'), ['phone_number' => '0765 000 111'])->assertSessionHasErrors('phone_number');
    $this->post(route('phone.verification.number'), ['phone_number' => '+254712345678'])->assertSessionHasErrors('phone_number');
});

test('people who have not verified their phone only reach the verification pages', function () {
    $user = User::factory()->unverifiedPhone()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('phone.verification.notice'));
    $this->getJson('/groups')->assertForbidden();
    $this->get(route('profile.show'))->assertRedirect(route('phone.verification.notice'));
    $this->get(route('phone.verification.notice'))->assertOk();
});

test('someone with a verified phone is sent past the verification page', function () {
    $this->actingAs(User::factory()->create())->get(route('phone.verification.notice'))->assertRedirect(route('dashboard'));
});

test('email can be added later, must be verified, and is what recovers a password', function () {
    Notification::fake();
    $user = User::factory()->withoutEmail()->create(['phone_number' => '0712345678']);

    $this->actingAs($user)->post(route('profile.email.update'), ['email' => 'Neema@Example.com'])->assertSessionHasNoErrors();

    expect($user->refresh())->email->toBe('neema@example.com')->email_verified_at->toBeNull();
    Notification::assertSentTo($user, QueuedVerifyEmail::class);

    $this->post(route('profile.email.update'), ['email' => 'not-an-email'])->assertSessionHasErrors('email');
    User::factory()->create(['email' => 'taken@example.com']);
    $this->post(route('profile.email.update'), ['email' => 'taken@example.com'])->assertSessionHasErrors('email');
});

test('a password reset link goes only to a verified email', function (string $kind) {
    Notification::fake();
    $user = match ($kind) {
        'verified' => User::factory()->create(['phone_number' => '0712345678']),
        'unverified' => User::factory()->unverified()->create(['phone_number' => '0712345678']),
        'none' => User::factory()->withoutEmail()->create(['phone_number' => '0712345678']),
    };

    $this->post(route('password.email'), ['login' => '+255 712 345 678'])->assertSessionHas('status');

    $kind === 'verified'
        ? Notification::assertSentTo($user, QueuedResetPassword::class)
        : Notification::assertNothingSent();
})->with(['verified', 'unverified', 'none']);

test('the sign-up form marks required and optional fields', function () {
    $this->get(route('register'))->assertOk()
        ->assertSee('Full name <span class="text-danger"', false)
        ->assertSee('Phone number <span class="text-danger"', false)
        ->assertSee('Email address <span class="text-muted fw-normal">(optional)</span>', false)
        ->assertSee('Password <span class="text-danger"', false);
    $this->get(route('login'))->assertSee('Phone number or email <span class="text-danger"', false);
});
