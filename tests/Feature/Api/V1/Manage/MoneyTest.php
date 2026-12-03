<?php

use App\Actions\PaymentManagement\ResolveFinancialCycle;
use App\Models\PaymentManagement\Contribution;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-04-15');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair, ['name' => 'Umoja']);
    $this->treasurer = User::factory()->create();
    addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->fund = createFundFor($this->group, ['name' => 'Savings', 'code' => 'SAV']);
    $this->method = $this->group->paymentMethods()->value('id');
    $this->url = fn (string $name, array $parameters = []) => route("api.v1.groups.manage.{$name}", [$this->group->id, ...$parameters]);
    $this->contribution = fn (array $overrides = []) => [
        'group_member_id' => $this->member->id, 'payment_method_id' => $this->method, 'contribution_date' => '2026-04-10', 'period' => '2026-04',
        'items' => [['group_fund_id' => $this->fund->id, 'amount' => 20000]], ...$overrides,
    ];
});

test('only leaders and the Treasurer reach the leader endpoints; a plain member is refused and a stranger finds nothing', function () {
    Sanctum::actingAs($this->plain);
    $this->getJson(($this->url)('contributions'))->assertForbidden();
    $this->getJson(($this->url)('loan-applications'))->assertForbidden();
    $this->getJson(($this->url)('members'))->assertForbidden();
    $this->getJson(($this->url)('abilities'))->assertOk()->assertJsonPath('data.can_manage_payments', false)->assertJsonPath('data.can_manage_members', false);

    Sanctum::actingAs(User::factory()->create());
    $this->getJson(($this->url)('contributions'))->assertNotFound();

    Sanctum::actingAs($this->treasurer);
    $this->getJson(($this->url)('contributions'))->assertOk();
    $this->getJson(($this->url)('abilities'))->assertOk()->assertJsonPath('data.can_manage_loans', true)->assertJsonPath('data.can_manage_members', false);
    $this->getJson(($this->url)('members'))->assertForbidden();

    Sanctum::actingAs($this->chair);
    $this->getJson(($this->url)('abilities'))->assertJsonPath('data.can_manage_members', true)->assertJsonPath('data.can_manage_share_outs', true);
});

test('a leader records a contribution for a member and approves it, and the member is told', function () {
    Sanctum::actingAs($this->treasurer);

    $id = $this->postJson(($this->url)('contributions.store'), ($this->contribution)())->assertCreated()
        ->assertJsonPath('data.status', 'pending')->assertJsonPath('data.total', '20000.00')->assertJsonPath('data.member.name', $this->plain->name)->json('data.id');

    $this->getJson(($this->url)('pending'))->assertJsonPath('data.contributions', 1);

    $this->patchJson(($this->url)('contributions.approve', [$id]))->assertOk()->assertJsonPath('message', 'Contribution approved.')->assertJsonPath('data.approved_by', $this->treasurer->name);
    $this->patchJson(($this->url)('contributions.approve', [$id]))->assertUnprocessable()->assertJsonPath('errors.record.0', 'Only a pending contribution can be approved.');

    expect($this->plain->notifications()->count())->toBe(1);
    $this->getJson(($this->url)('pending'))->assertJsonPath('data.contributions', 0);
});

test('a contribution is validated against the group, and can be listed, corrected and deleted', function () {
    Sanctum::actingAs($this->chair);
    $other = createGroupFor(User::factory()->create(), ['name' => 'Elsewhere']);
    $stranger = addMemberTo($other, User::factory()->create());

    $this->postJson(($this->url)('contributions.store'), ($this->contribution)(['group_member_id' => $stranger->id]))->assertUnprocessable()->assertJsonValidationErrors('group_member_id');
    $this->postJson(($this->url)('contributions.store'), ($this->contribution)(['items' => []]))->assertUnprocessable()->assertJsonValidationErrors('items');

    $id = $this->postJson(($this->url)('contributions.store'), ($this->contribution)())->assertCreated()->json('data.id');
    $this->getJson(($this->url)('contributions').'?status=pending&q='.urlencode($this->member->member_number))->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('totals.amount', '20000.00');
    $this->getJson(($this->url)('contributions').'?status=approved')->assertOk()->assertJsonCount(0, 'data');

    $this->putJson(($this->url)('contributions.update', [$id]), ($this->contribution)(['items' => [['group_fund_id' => $this->fund->id, 'amount' => 25000]]]))
        ->assertOk()->assertJsonPath('data.total', '25000.00');

    $this->deleteJson(($this->url)('contributions.destroy', [$id]))->assertOk();
    expect(Contribution::query()->count())->toBe(0);
});

test('a contribution of another group cannot be opened or approved through this group', function () {
    $other = createGroupFor($chair = User::factory()->create(), ['name' => 'Elsewhere']);
    $theirs = $other->contributions()->create([
        'financial_cycle_id' => app(ResolveFinancialCycle::class)->handle($other, now(), $chair->id)->id,
        'group_member_id' => addMemberTo($other, User::factory()->create())->id, 'contribution_number' => 'X-1', 'contribution_date' => '2026-04-01',
        'total_amount' => 100, 'payment_method_id' => $other->paymentMethods()->value('id'), 'status' => 'pending',
    ]);

    Sanctum::actingAs($this->chair);
    $this->getJson(($this->url)('contributions.show', [$theirs->id]))->assertNotFound();
    $this->patchJson(($this->url)('contributions.approve', [$theirs->id]))->assertNotFound();
    expect($theirs->refresh()->status)->toBe('pending');
});

test('several contributions are approved at once, skipping those that are not pending', function () {
    Sanctum::actingAs($this->chair);
    $ids = collect([1, 2])->map(fn () => $this->postJson(($this->url)('contributions.store'), ($this->contribution)())->json('data.id'));
    $this->patchJson(($this->url)('contributions.approve', [$ids[0]]))->assertOk();

    $this->postJson(($this->url)('contributions.approve-many'), ['ids' => $ids->all()])->assertOk()->assertJsonPath('data.approved', 1)->assertJsonPath('data.skipped', 1);
});

test('a write sent twice with the same Idempotency-Key is recorded once', function () {
    Sanctum::actingAs($this->chair);
    $send = fn () => $this->withHeader('Idempotency-Key', 'phone-123')->postJson(($this->url)('contributions.store'), ($this->contribution)());

    $first = $send()->assertCreated();
    $second = $send()->assertCreated()->assertHeader('Idempotent-Replayed', 'true');

    expect($second->json('data.id'))->toBe($first->json('data.id'))->and(Contribution::query()->count())->toBe(1);
});

test('a penalty is recorded, partly paid and then waived, only while something is owed', function () {
    $type = $this->group->fineTypes()->create(['name' => 'Absent', 'code' => 'ABSENT', 'default_amount' => 2000, 'calculation_type' => 'fixed', 'status' => 'active']);
    Sanctum::actingAs($this->treasurer);

    $id = $this->postJson(($this->url)('fines.store'), ['group_member_id' => $this->member->id, 'fine_type_id' => $type->id, 'reason' => 'Missed a meeting', 'fine_date' => '2026-04-10', 'amount' => 2000])
        ->assertCreated()->assertJsonPath('data.balance', '2000.00')->assertJsonPath('data.status', 'pending')->json('data.id');

    $this->postJson(($this->url)('fines.pay', [$id]), ['amount' => 500, 'payment_method_id' => $this->method, 'payment_date' => '2026-04-12'])
        ->assertOk()->assertJsonPath('data.status', 'partial')->assertJsonPath('data.balance', '1500.00');
    $this->postJson(($this->url)('fines.pay', [$id]), ['amount' => 9000, 'payment_method_id' => $this->method, 'payment_date' => '2026-04-12'])->assertUnprocessable()->assertJsonValidationErrors('amount');

    $this->patchJson(($this->url)('fines.waive', [$id]), ['waiver_reason' => 'Was in hospital'])->assertOk()->assertJsonPath('data.status', 'waived')->assertJsonPath('data.balance', '0.00');
    $this->patchJson(($this->url)('fines.waive', [$id]), ['waiver_reason' => 'Again'])->assertUnprocessable()->assertJsonPath('errors.record.0', 'Only an unpaid fine can be waived.');
    $this->getJson(($this->url)('fines').'?status=waived')->assertJsonCount(1, 'data');
});

test('cycles are created, opened, closed and deleted, and a closed one cannot be edited', function () {
    $frequency = $this->group->contributionFrequencies()->value('id');
    Sanctum::actingAs($this->chair);

    $id = $this->postJson(($this->url)('cycles.store'), ['name' => 'Cycle 2027', 'contribution_frequency_id' => $frequency, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'])
        ->assertCreated()->assertJsonPath('data.status', 'draft')->json('data.id');
    $this->postJson(($this->url)('cycles.store'), ['name' => 'Clash', 'contribution_frequency_id' => $frequency, 'start_date' => '2027-06-01', 'end_date' => '2027-08-01'])->assertUnprocessable()->assertJsonValidationErrors('start_date');

    $this->patchJson(($this->url)('cycles.open', [$id]))->assertOk()->assertJsonPath('data.status', 'open');
    $this->patchJson(($this->url)('cycles.close', [$id]))->assertOk()->assertJsonPath('data.status', 'closed');
    $this->putJson(($this->url)('cycles.update', [$id]), ['name' => 'Renamed', 'contribution_frequency_id' => $frequency, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31'])
        ->assertUnprocessable()->assertJsonPath('errors.record.0', 'A closed cycle cannot be edited.');
    $this->deleteJson(($this->url)('cycles.destroy', [$id]))->assertOk();
});

test('expenses go from draft to approved to paid, and incomes from pending to approved', function () {
    Sanctum::actingAs($this->treasurer);
    $expense = ['group_fund_id' => $this->fund->id, 'group_expense_category_id' => $this->group->groupExpenseCategories()->value('id'), 'payment_method_id' => $this->method,
        'expense_date' => '2026-04-10', 'description' => 'Hall hire', 'amount' => 45000, 'payee_name' => 'Community Hall'];
    $id = $this->postJson(($this->url)('expenses.store'), $expense)->assertCreated()->assertJsonPath('data.status', 'draft')->assertJsonPath('data.amount', '45000.00')->json('data.id');

    $this->patchJson(($this->url)('expenses.pay', [$id]))->assertUnprocessable()->assertJsonPath('errors.record.0', 'Only an approved expense can be paid.');
    $this->patchJson(($this->url)('expenses.approve', [$id]))->assertOk()->assertJsonPath('data.can_pay', true);
    $this->patchJson(($this->url)('expenses.pay', [$id]))->assertOk()->assertJsonPath('data.status', 'paid');
    $this->getJson(($this->url)('expenses').'?status=paid')->assertJsonCount(1, 'data');

    $income = ['group_fund_id' => $this->fund->id, 'income_category_id' => $this->group->incomeCategories()->value('id'), 'payment_method_id' => $this->method,
        'income_date' => '2026-04-10', 'description' => 'Hall rental', 'amount' => 30000];
    $incomeId = $this->postJson(($this->url)('incomes.store'), $income)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
    $this->patchJson(($this->url)('incomes.approve', [$incomeId]))->assertOk()->assertJsonPath('data.status', 'approved');
    $this->patchJson(($this->url)('incomes.approve', [$incomeId]))->assertUnprocessable();
});

test('the options for the leader forms list only active choices of the group', function () {
    Sanctum::actingAs($this->chair);

    $data = $this->getJson(($this->url)('options'))->assertOk()->json('data');

    expect(array_column($data['members'], 'id'))->toContain($this->member->id)
        ->and(array_column($data['funds'], 'id'))->toContain($this->fund->id)
        ->and($data['payment_methods'])->not->toBeEmpty();
});
