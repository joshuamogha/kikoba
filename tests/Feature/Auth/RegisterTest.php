<?php

use App\Models\UserManagement\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

function registrationData(array $overrides = []): array
{
    return array_merge([
        'name' => 'Amina Juma',
        'phone_number' => '0712 345 678',
        'email' => 'Amina@Example.com',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ], $overrides);
}

test('the registration page is displayed', function () {
    $this->get(route('register'))->assertOk()->assertSee('Create your account.');
});

test('new users can register, are texted a code and are sent a queued verification email', function () {
    Notification::fake();

    $this->post(route('register'), registrationData())
        ->assertRedirect(route('phone.verification.notice'));

    $user = User::query()->where('email', 'amina@example.com')->firstOrFail();

    expect($user->phone_number)->toBe('255712345678')
        ->and($user->is_active)->toBeTrue()
        ->and($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->hasVerifiedPhone())->toBeFalse();

    $this->assertAuthenticatedAs($user);

    Notification::assertSentTo($user, QueuedVerifyEmail::class);
});

test('the verification notification is queued', function () {
    expect(new QueuedVerifyEmail)->toBeInstanceOf(ShouldQueue::class);
});

test('registration validates its input', function (array $overrides, string $field) {
    $this->post(route('register'), registrationData($overrides))->assertSessionHasErrors($field);

    $this->assertGuest();
})->with([
    'missing name' => [['name' => ''], 'name'],
    'bad phone' => [['phone_number' => 'abc'], 'phone_number'],
    'missing phone' => [['phone_number' => ''], 'phone_number'],
    'a landline' => [['phone_number' => '022 211 0000'], 'phone_number'],
    'a foreign number' => [['phone_number' => '+254712345678'], 'phone_number'],
    'invalid email' => [['email' => 'not-an-email'], 'email'],
    'short password' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'mismatched password' => [['password_confirmation' => 'different'], 'password'],
]);

test('duplicate phone numbers and emails are rejected', function () {
    User::factory()->create(['phone_number' => '0712345678', 'email' => 'amina@example.com']);

    $this->post(route('register'), registrationData())
        ->assertSessionHasErrors(['phone_number', 'email']);

    // Written another way, it is the same number.
    $this->post(route('register'), registrationData(['phone_number' => '+255 712 345 678', 'email' => '']))
        ->assertSessionHasErrors('phone_number');
});

test('the sign-up form is in two columns, with the email field across both', function () {
    $this->get(route('register'))->assertOk()
        ->assertSee('<main class="sign-in-shell is-wide">', false)
        ->assertSee('<div class="sign-in-grid">', false)
        ->assertSee('<div class="sign-in-field is-wide">', false)
        ->assertSeeInOrder(['name="name"', 'name="phone_number"', 'name="email"', 'name="password"', 'name="password_confirmation"'], false);

    expect(substr_count($this->get(route('register'))->getContent(), '<div class="sign-in-field is-wide">'))->toBe(1);
});

test('the other sign-in pages keep one column', function () {
    foreach (['login', 'password.request'] as $page) {
        $this->get(route($page))->assertOk()->assertDontSee('sign-in-shell is-wide', false)->assertDontSee('<div class="sign-in-grid">', false);
    }
});

test('letters in the phone field are called an invalid number, not a missing one', function () {
    $this->post(route('register'), registrationData(['phone_number' => 'abc']))
        ->assertSessionHasErrors(['phone_number' => 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.']);
});
