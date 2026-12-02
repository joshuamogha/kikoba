<?php

use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('every way of writing a Tanzanian mobile number is the same number', function (string $typed) {
    expect(User::normalizePhone($typed))->toBe('255745520855')->and(User::isTanzanianMobile($typed))->toBeTrue();
})->with(['0745520855', '0745 520 855', '745520855', '255745520855', '+255 745 520 855', '00255745520855', '074-552-0855']);

test('other numbers are not Tanzanian mobile numbers', function (string $typed) {
    expect(User::isTanzanianMobile($typed))->toBeFalse();
})->with(['a landline' => '0222110000', 'kenya' => '+254712345678', 'too short' => '074552085', 'letters' => 'abc']);

test('a number is stored the same whichever way it was typed, for users and group members', function () {
    $user = User::factory()->create(['phone_number' => '0745 520 855']);

    expect($user->refresh()->phone_number)->toBe('255745520855')
        ->and((new GroupMember(['phone_number' => '+255745520855']))->phone_number)->toBe('255745520855');
});

test('people sign in with the number written either way, or with their email', function (string $typed) {
    User::factory()->create(['phone_number' => '0745520855', 'email' => 'neema@example.com', 'password' => 'secret-pass-1']);

    $this->post(route('login'), ['login' => $typed, 'password' => 'secret-pass-1'])->assertRedirect(route('dashboard'));
    $this->assertAuthenticated();
})->with(['0745520855', '255745520855', '+255745520855', '745520855', 'Neema@Example.com']);

test('someone without an email signs in with their phone number', function () {
    User::factory()->withoutEmail()->create(['phone_number' => '0745520855', 'password' => 'secret-pass-1']);

    $this->post(route('login'), ['login' => '255745520855', 'password' => 'secret-pass-1'])->assertRedirect(route('dashboard'));
});

test('the same number written differently shares one sign-in limit', function () {
    $user = User::factory()->create(['phone_number' => '0745520855']);

    foreach (['0745520855', '+255745520855', '255745520855', '745520855', '0745 520 855'] as $typed) {
        $this->post(route('login'), ['login' => $typed, 'password' => 'wrong']);
    }

    $this->post(route('login'), ['login' => '0745520855', 'password' => 'password'])->assertSessionHasErrors('login');
    $this->assertGuest();
    expect($user->exists)->toBeTrue();
});

test('searching by a typed number finds it however it is stored', function () {
    $admin = User::factory()->platformAdmin()->create();
    User::factory()->create(['name' => 'Baraka Mollel', 'phone_number' => '0712000111']);
    User::factory()->create(['name' => 'Zainab Mrisho', 'phone_number' => '0765999888']);

    foreach (['0712000', '+255 712 000', '255712000', '712000'] as $term) {
        expect(collect($this->actingAs($admin)->getJson(route('users.index', ['q' => $term]))->json('data'))->pluck('name')->all())->toBe(['Baraka Mollel']);
    }
});

test('the migration stores existing numbers one way and stops when two would clash', function () {
    $migration = require database_path('migrations/'.collect(scandir(database_path('migrations')))->first(fn (string $file) => str_contains($file, 'normalize_phone_numbers')));
    $first = User::factory()->create();
    $second = User::factory()->create();
    DB::table('users')->where('id', $first->id)->update(['phone_number' => '0711111111']);
    DB::table('users')->where('id', $second->id)->update(['phone_number' => '+255722222222']);

    $migration->up();

    expect(User::query()->whereKey([$first->id, $second->id])->pluck('phone_number')->sort()->values()->all())->toBe(['255711111111', '255722222222']);

    // The same number written two ways on two accounts: the migration names them instead of merging.
    DB::table('users')->where('id', $first->id)->update(['phone_number' => '0733333333']);
    DB::table('users')->where('id', $second->id)->update(['phone_number' => '+255733333333']);

    expect(fn () => $migration->up())->toThrow(RuntimeException::class, 'would be shared');
    expect(DB::table('users')->where('id', $first->id)->value('phone_number'))->toBe('0733333333');
});
