<?php

use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->admin = User::factory()->platformAdmin()->create(['name' => 'Platform Admin']);
    $this->chairA = User::factory()->create(['name' => 'Chair Alpha', 'phone_number' => '0712000111', 'email' => 'alpha@example.com']);
    $this->chairB = User::factory()->create(['name' => 'Chair Beta', 'phone_number' => '0765999888', 'email' => 'beta@example.com']);
    $this->alone = User::factory()->create(['name' => 'Alone Ally', 'phone_number' => '0788111222']);
    $this->groupA = createGroupFor($this->chairA, ['name' => 'Alpha Group']);
    $this->groupB = createGroupFor($this->chairB, ['name' => 'Beta Group']);
    addMemberTo($this->groupA, $this->chairB);
});

function listedNames(array $query = []): array
{
    return collect(test()->actingAs(test()->admin)->getJson(route('users.index', $query))->assertOk()->json('data'))->pluck('name')->all();
}

test('the list is paged and sorted by name with each user\'s details', function () {
    $response = $this->actingAs($this->admin)->getJson(route('users.index'))->assertOk();

    expect($response->json('data.0.name'))->toBe('Alone Ally')
        ->and($response->json('meta.total'))->toBe(4)
        ->and(collect($response->json('data'))->firstWhere('name', 'Chair Beta'))
        ->phone->toBe('255765999888')->groups_count->toBe(2)->email_verified->toBeTrue()->is_active->toBeTrue()->can_verify_email->toBeFalse();
});

test('searching finds users by name, email or a phone number written any way', function (string $term, array $expected) {
    expect(listedNames(['q' => $term]))->toBe($expected);
})->with([
    'part of a name' => ['Alpha', ['Chair Alpha']],
    'an email' => ['beta@example', ['Chair Beta']],
    'a phone number with a zero' => ['0765999', ['Chair Beta']],
    'a phone number with the country code' => ['+255 765 999', ['Chair Beta']],
    'no match' => ['zzz', []],
]);

test('the list can be filtered by group, and by people who belong to none', function () {
    expect(listedNames(['group_id' => $this->groupA->id]))->toBe(['Chair Alpha', 'Chair Beta'])
        ->and(listedNames(['group_id' => $this->groupB->id]))->toBe(['Chair Beta'])
        ->and(listedNames(['group_id' => 'none']))->toBe(['Alone Ally', 'Platform Admin']);
});

test('search and the group filter work together', function () {
    expect(listedNames(['group_id' => $this->groupA->id, 'q' => 'Beta']))->toBe(['Chair Beta'])
        ->and(listedNames(['group_id' => $this->groupB->id, 'q' => 'Alpha']))->toBe([])
        ->and(listedNames(['group_id' => 'not-a-group']))->toHaveCount(4);
});

test('the page offers every group to filter by, and only platform admins see anything', function () {
    $page = $this->actingAs($this->admin)->get(route('users.index'))->assertOk();

    $page->assertSee('<user-list', false)->assertSee('Alpha Group')->assertSee('Beta Group');

    $this->actingAs($this->chairA)->getJson(route('users.index'))->assertForbidden();
    $this->actingAs($this->chairA)->get(route('users.index'))->assertForbidden();
    auth()->logout();
    $this->getJson(route('users.index'))->assertUnauthorized();
});
