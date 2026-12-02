<?php

use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->treasurer = User::factory()->create();
    addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    $this->plain = User::factory()->create();
    $this->plainMember = addMemberTo($this->group, $this->plain);
});

test('the group tab and the User Management list return exactly the same data', function () {

    $this->actingAs($this->chair);
    $groupList = $this->getJson(route('groups.members.index', $this->group))->assertOk()->json();
    $sharedList = $this->getJson(route('members.index', ['group_id' => $this->group->id]))->assertOk()->json();

    // Only the paging links differ, because they point at the page that was asked.
    expect(Arr::only($sharedList, ['data', 'can_manage', 'options']))->toBe(Arr::only($groupList, ['data', 'can_manage', 'options']))
        ->and(collect($groupList['data'])->every(fn (array $member) => array_key_exists('roles', $member) && array_key_exists('shares_count', $member)))->toBeTrue();
});

test('both pages use the one member list component', function () {
    $this->actingAs($this->chair)->get(route('groups.members.index', $this->group))->assertOk()->assertSee('<member-list', false)->assertDontSee('<group-members', false);
    $this->get(route('members.index'))->assertOk()->assertSee('<member-list', false);
});

test('the list tells managers what the actions need and gives members nothing extra', function () {
    $manager = $this->actingAs($this->chair)->getJson(route('groups.members.index', $this->group))->assertOk();

    expect($manager->json('can_manage'))->toBeTrue()
        ->and(collect($manager->json('options.membership_types'))->pluck('label')->all())->toContain('Ordinary Member')
        ->and(collect($manager->json('options.assignable_roles'))->pluck('name')->all())->toContain('Treasurer')->not->toContain('Member');

    // The treasurer manages money, not members.
    $this->actingAs($this->treasurer)->getJson(route('groups.members.index', $this->group))->assertJsonPath('can_manage', false)->assertJsonPath('options', null);

    $this->actingAs($this->plain)->getJson(route('groups.members.index', $this->group))
        ->assertOk()->assertJsonPath('can_manage', false)->assertJsonPath('options', null);
});

test('the member page offers the Actions tab data only to those who manage the group', function () {
    $manager = $this->actingAs($this->chair)->getJson(route('members.show', $this->plainMember))->assertOk();

    expect($manager->json('data.can_manage'))->toBeTrue()
        ->and($manager->json('data.manage.row.id'))->toBe($this->plainMember->id)
        ->and($manager->json('data.manage.row.membership_type.id'))->toBeInt()
        ->and($manager->json('data.manage.row.roles.0.name'))->toBe('Member')
        ->and(collect($manager->json('data.manage.options.assignable_roles'))->pluck('name')->all())->toContain('Chairperson');

    // A member looking at their own page can read it but gets no actions.
    $self = $this->actingAs($this->plain)->getJson(route('members.show', $this->plainMember))->assertOk();

    expect($self->json('data.can_manage'))->toBeFalse()->and($self->json('data.manage'))->toBeNull();
});

test('the actions the tab uses stay protected on the server', function () {
    $this->actingAs($this->plain);

    $this->putJson(route('groups.members.update', [$this->group, $this->plainMember]), ['name' => 'X'])->assertForbidden();
    $this->patchJson(route('groups.members.status', [$this->group, $this->plainMember]), ['status' => 'suspended'])->assertForbidden();
    $this->deleteJson(route('groups.members.destroy', [$this->group, $this->plainMember]))->assertForbidden();
    $this->postJson(route('groups.members.roles.store', [$this->group, $this->plainMember]), ['group_role_id' => 1])->assertForbidden();

    expect($this->plainMember->refresh())->membership_status->toBe('active');
});
