<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Models\NotificationManagement\DeviceToken;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->user = User::factory()->create(['password' => 'old-password-1', 'email' => 'asha@example.com']);
    $this->member = addMemberTo($this->group, $this->user);
});

test('a user deletes their account on the website and their details are removed', function () {
    $this->actingAs($this->user)->from(route('profile.show'))
        ->delete(route('profile.destroy'), ['password' => 'old-password-1'])
        ->assertRedirect(route('home'));

    $this->assertGuest();

    $user = $this->user->refresh();
    expect($user->name)->toBe('Deleted account')
        ->and($user->email)->toBeNull()
        ->and($user->phone_number)->toBe('deleted-'.$user->id)
        ->and($user->canSignIn())->toBeFalse();

    $member = $this->member->refresh();
    expect($member->name)->toBe('Deleted member')
        ->and($member->phone_number)->toBe('deleted-'.$member->id)
        ->and($member->membership_status)->toBe('exited');
});

test('the password has to be right to delete the account', function () {
    $this->actingAs($this->user)->from(route('profile.show'))
        ->delete(route('profile.destroy'), ['password' => 'wrong'])
        ->assertSessionHasErrorsIn('deleteAccount', 'password');

    expect($this->user->refresh()->name)->not->toBe('Deleted account');
});

test('a user with an unpaid loan cannot delete their account', function () {
    $this->travelTo('2026-01-15 09:00');
    FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    app(RecordExistingLoan::class)->handle(
        $this->group, createLoanProductFor($this->group, ['interest_rate' => 0]), $this->chair,
        ['group_member_id' => $this->member->id, 'requested_amount' => 300000, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2025-11-01'), Carbon::parse('2025-11-01'),
    );

    $this->actingAs($this->user)->from(route('profile.show'))
        ->delete(route('profile.destroy'), ['password' => 'old-password-1'])
        ->assertSessionHasErrorsIn('deleteAccount', 'delete');

    expect($this->user->refresh()->name)->not->toBe('Deleted account');
});

test('a platform administrator cannot delete their account', function () {
    $admin = User::factory()->platformAdmin()->create(['password' => 'old-password-1']);

    $this->actingAs($admin)->from(route('profile.show'))
        ->delete(route('profile.destroy'), ['password' => 'old-password-1'])
        ->assertSessionHasErrorsIn('deleteAccount', 'delete');
});

test('a user deletes their account from the mobile app and loses every token and device', function () {
    $token = $this->user->createToken('phone')->plainTextToken;
    DeviceToken::factory()->create(['user_id' => $this->user->id]);

    $this->deleteJson(route('api.v1.me.destroy'), ['password' => 'wrong'], ['Authorization' => "Bearer {$token}"])
        ->assertUnprocessable()->assertJsonValidationErrors('password');

    $this->deleteJson(route('api.v1.me.destroy'), ['password' => 'old-password-1'], ['Authorization' => "Bearer {$token}"])
        ->assertOk()->assertJsonPath('message', 'Your account has been deleted.');

    expect($this->user->tokens()->count())->toBe(0)
        ->and($this->user->deviceTokens()->count())->toBe(0)
        ->and($this->user->refresh()->status)->toBe('deleted');
});

test('the public deletion instructions page is available without signing in', function () {
    $this->get(route('delete-account'))->assertOk()->assertSee('Delete account');
});
