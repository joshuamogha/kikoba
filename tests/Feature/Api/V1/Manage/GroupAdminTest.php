<?php

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\GroupMemberRole;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair, ['name' => 'Umoja']);
    $this->treasurer = User::factory()->create();
    $this->treasurerMember = addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->typeId = (int) $this->group->membershipTypes()->orderBy('id')->value('id');
    $this->url = fn (string $name, array $parameters = []) => route("api.v1.groups.manage.{$name}", [$this->group->id, ...$parameters]);
});

test('leaders list, add, edit and suspend members, and the Treasurer may not', function () {
    Sanctum::actingAs($this->chair);

    $this->getJson(($this->url)('members'))->assertOk()->assertJsonFragment(['name' => $this->plain->name]);
    $this->postJson(($this->url)('members.store'), ['login' => '0712345678', 'name' => 'New Person', 'membership_type_id' => $this->typeId])->assertCreated()->assertJsonPath('data.name', 'New Person');
    $this->putJson(($this->url)('members.update', [$this->member->id]), ['name' => 'Renamed', 'membership_type_id' => $this->typeId])->assertOk()->assertJsonPath('data.name', 'Renamed');
    $this->patchJson(($this->url)('members.status', [$this->member->id]), ['status' => 'suspended'])->assertOk()->assertJsonPath('data.membership_status', 'suspended');
    $this->postJson(($this->url)('members.store'), ['login' => '0712345678', 'name' => 'Again', 'membership_type_id' => $this->typeId])
        ->assertUnprocessable()->assertJsonPath('errors.login.0', 'That phone number already belongs to a member of this group.');

    Sanctum::actingAs($this->treasurer);
    $this->postJson(($this->url)('members.store'), ['login' => '0712999888', 'name' => 'Nope', 'membership_type_id' => $this->typeId])->assertForbidden();
});

test('roles are listed, handed out and ended, and the only Chairperson cannot be removed', function () {
    Sanctum::actingAs($this->chair);

    $this->getJson(($this->url)('roles'))->assertOk()->assertJsonFragment(['name' => 'Treasurer']);
    $this->postJson(($this->url)('members.roles.store', [$this->member->id]), ['group_role_id' => systemRoleId('Treasurer')])->assertCreated();
    $assignment = GroupMemberRole::query()->where('group_member_id', $this->member->id)->where('group_role_id', systemRoleId('Treasurer'))->sole();
    $this->postJson(($this->url)('members.roles.store', [$this->member->id]), ['group_role_id' => systemRoleId('Treasurer')])->assertUnprocessable()->assertJsonValidationErrors('group_role_id');
    $this->deleteJson(($this->url)('members.roles.destroy', [$this->member->id, $assignment->id]))->assertOk();

    $chairMember = $this->group->groupMembers()->where('user_id', $this->chair->id)->first();
    $chairRole = GroupMemberRole::query()->where('group_member_id', $chairMember->id)->where('group_role_id', systemRoleId('Chairperson'))->sole();
    $this->deleteJson(($this->url)('members.roles.destroy', [$chairMember->id, $chairRole->id]))->assertUnprocessable()->assertJsonPath('errors.record.0', 'A group must keep a Chairperson. Assign another Chairperson first.');

    // A role assignment cannot be ended through another member.
    $this->deleteJson(($this->url)('members.roles.destroy', [$this->member->id, $chairRole->id]))->assertNotFound();
});

test('the reports answer as figures for the money roles, and share-outs are listed for them', function () {
    Sanctum::actingAs($this->treasurer);

    $this->getJson(($this->url)('reports.dashboard'))->assertOk()->assertJsonPath('group.id', $this->group->id)->assertJsonStructure(['data']);
    $this->getJson(($this->url)('reports.group-statement'))->assertOk();
    $this->getJson(($this->url)('reports.cash-reconciliation'))->assertOk();
    $this->getJson(($this->url)('share-outs'))->assertOk();
    $this->getJson(($this->url)('shares'))->assertOk();

    Sanctum::actingAs($this->plain);
    $this->getJson(($this->url)('reports.dashboard'))->assertForbidden();
    $this->getJson(($this->url)('share-outs'))->assertForbidden();
});

test('a share-out is calculated and shown by the money roles, and the website rules still refuse an empty one, and only for their own group', function () {
    $cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    createFundFor($this->group, ['name' => 'Savings', 'code' => 'SAV', 'fund_type_id' => $this->group->fundTypes()->where('code', 'SAV')->value('id')]);
    Sanctum::actingAs($this->treasurer);

    $this->postJson(($this->url)('share-outs.store'), [])->assertUnprocessable();

    $this->postJson(($this->url)('share-outs.store'), ['financial_cycle_id' => $cycle->id, 'settings' => shareOutSettings()])->assertCreated();
    $shareOut = ShareOut::query()->sole();

    $this->getJson(($this->url)('share-outs.show', [$shareOut->id]))->assertOk();
    $this->getJson(($this->url)('share-outs'))->assertOk()->assertJsonCount(1, 'data');
    $this->patchJson(($this->url)('share-outs.approve', [$shareOut->id]))->assertUnprocessable()->assertJsonPath('errors.status.0', 'There are no members to pay in this share out.');

    $other = createGroupFor(User::factory()->create(), ['name' => 'Elsewhere']);
    Sanctum::actingAs($this->chair);
    $this->getJson(route('api.v1.groups.manage.share-outs.show', [$other->id, $shareOut->id]))->assertNotFound();
    $this->patchJson(route('api.v1.groups.manage.share-outs.payments.reverse', [$this->group->id, $shareOut->id, 999]))->assertNotFound();
});
