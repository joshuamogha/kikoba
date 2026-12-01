<?php

use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

function changePassword(User $user, array $data = [])
{
    return test()->actingAs($user)->from(route('profile.show'))->post(route('profile.password.update'), [
        'current_password' => 'old-password-1', 'password' => 'new-password-2', 'password_confirmation' => 'new-password-2', ...$data,
    ]);
}

test('the profile page has a change password form', function () {
    $this->actingAs(User::factory()->create())->get(route('profile.show'))->assertOk()
        ->assertSee('Change password')->assertSee('Current password')->assertSee('Confirm new password');
});

test('a user can change their password, and signs in with the new one only', function () {
    $user = User::factory()->create(['password' => 'old-password-1', 'phone_number' => '0712345678']);

    changePassword($user)->assertRedirect(route('profile.show'))->assertSessionHas('password-status')->assertSessionHasNoErrors();

    expect(Hash::check('new-password-2', $user->refresh()->password))->toBeTrue()->and(Hash::check('old-password-1', $user->password))->toBeFalse();

    auth()->logout();
    $this->post(route('login'), ['login' => '0712345678', 'password' => 'old-password-1'])->assertSessionHasErrors('login');
    $this->post(route('login'), ['login' => '0712345678', 'password' => 'new-password-2'])->assertRedirect(route('dashboard'));
});

test('other devices are signed out and the remember token is renewed', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create(['password' => 'old-password-1']);
    $other = User::factory()->create();
    $row = fn (string $id, int $userId) => ['id' => $id, 'user_id' => $userId, 'payload' => '', 'last_activity' => now()->timestamp];
    DB::table('sessions')->insert([$row('other-device', $user->id), $row('someone-else', $other->id)]);
    $before = $user->remember_token;

    changePassword($user)->assertSessionHasNoErrors();

    // The device used to change it stays signed in, the user's other device goes, another user's session is untouched.
    expect(DB::table('sessions')->pluck('id')->all())->toContain('someone-else')->not->toContain('other-device')
        ->and($user->refresh()->remember_token)->not->toBe($before);
});

test('the change is refused with a wrong current password, a weak or unconfirmed new one, or the same password', function (array $data, string $field) {
    $user = User::factory()->create(['password' => 'old-password-1']);

    changePassword($user, $data)->assertSessionHasErrorsIn('updatePassword', $field);

    expect(Hash::check('old-password-1', $user->refresh()->password))->toBeTrue();
})->with([
    'wrong current password' => [['current_password' => 'not-it'], 'current_password'],
    'missing current password' => [['current_password' => ''], 'current_password'],
    'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'password'],
    'not confirmed' => [['password_confirmation' => 'different-3'], 'password'],
    'the same password' => [['password' => 'old-password-1', 'password_confirmation' => 'old-password-1'], 'password'],
]);

test('the wrong current password is explained on the page', function () {
    $user = User::factory()->create(['password' => 'old-password-1']);

    changePassword($user, ['current_password' => 'not-it']);

    $this->followingRedirects()->actingAs($user)->get(route('profile.show'))->assertSee('The current password is not correct.');
});

test('guests and people who have not verified their phone cannot change a password', function () {
    $this->post(route('profile.password.update'), ['password' => 'new-password-2'])->assertRedirect(route('login'));

    $user = User::factory()->unverifiedPhone()->create(['password' => 'old-password-1']);
    changePassword($user)->assertRedirect(route('phone.verification.notice'));

    expect(Hash::check('old-password-1', $user->refresh()->password))->toBeTrue();
});

test('the change is limited to six tries a minute', function () {
    $user = User::factory()->create(['password' => 'old-password-1']);

    foreach (range(1, 6) as $attempt) {
        changePassword($user, ['current_password' => 'wrong']);
    }

    changePassword($user)->assertStatus(429);
});
