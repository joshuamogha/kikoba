<?php

use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\GroupFund;
use App\Models\PaymentManagement\IncomeCategory;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-15 09:00');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->a = addMemberTo($this->group, User::factory()->create());
    $this->b = addMemberTo($this->group, User::factory()->create());
    $this->group->groupMembers()->update(['joined_at' => '2024-01-01']);
    $this->chairMember = $this->group->groupMembers()->orderBy('id')->firstOrFail();
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    $this->general = createFundFor($this->group, ['name' => 'General', 'code' => 'GEN']);
    $this->projects = createFundFor($this->group, ['name' => 'Projects', 'code' => 'PRJ']);
    [$this->fees, $this->interest] = $this->group->incomeCategories()->orderBy('id')->take(2)->get()->all();
});

function incomeOf(IncomeCategory $type, GroupFund $fund, int|float $amount, string $date = '2025-06-01', string $status = 'approved'): void
{
    test()->group->groupIncomes()->forceCreate([
        'financial_cycle_id' => test()->cycle->id, 'group_fund_id' => $fund->id, 'income_category_id' => $type->id,
        'income_number' => 'I-'.uniqid(), 'income_date' => $date, 'description' => 'Income', 'amount' => $amount,
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'status' => $status, 'received_by' => test()->chair->id,
    ]);
}

function expenseOn(GroupFund $fund, int|float $amount): void
{
    test()->group->groupExpenses()->forceCreate([
        'financial_cycle_id' => test()->cycle->id, 'group_fund_id' => $fund->id, 'expense_number' => 'E-'.uniqid(),
        'group_expense_category_id' => test()->group->groupExpenseCategories()->value('id'), 'expense_date' => '2025-06-02',
        'description' => 'Cost', 'amount' => $amount, 'payee_name' => 'Duka', 'status' => 'paid', 'paid_at' => '2025-06-02',
        'requested_by' => test()->chair->id,
    ]);
}

/**
 * @param  array<int, IncomeCategory>  $types
 * @param  array<string, mixed>  $settings
 */
function sharingEqually(array $types, array $settings = []): ShareOut
{
    test()->actingAs(test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => test()->cycle->id,
        'settings' => shareOutSettings(['equal_income_categories' => array_map(fn (IncomeCategory $type) => $type->id, $types), ...$settings]),
    ])->assertCreated();

    return ShareOut::query()->sole();
}

function incomeShareOf($member): string
{
    return MemberShareOut::query()->where('group_member_id', $member->id)->value('shared_income') ?? '0.00';
}

test('ticked income less its expenses is split equally among active members and leaves the profit', function () {
    app(RecordSharePurchase::class)->handle($this->group, $this->a, $this->chair, 10, Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 10000, null);
    incomeOf($this->fees, $this->general, 389160);
    incomeOf($this->interest, $this->general, 50000);
    expenseOn($this->general, 300000);

    $shareOut = sharingEqually([$this->fees]);

    // 89,160 among three members; the unticked 50,000 stays profit, for the only shareholder.
    expect($shareOut)->total_shared_income->toBe('89160.00')->distributable_profit->toBe('50000.00')
        ->and([incomeShareOf($this->chairMember), incomeShareOf($this->a), incomeShareOf($this->b)])->toBe(['29720.00', '29720.00', '29720.00'])
        ->and(MemberShareOut::query()->where('group_member_id', $this->a->id)->value('net_payable'))->toEqual(179720)
        ->and(MemberShareOut::query()->where('group_member_id', $this->b->id)->value('net_payable'))->toEqual(29720);
});

test('with nothing ticked general income stays profit', function () {
    incomeOf($this->fees, $this->general, 9000);

    expect(sharingEqually([]))->total_shared_income->toBe('0.00')->distributable_profit->toBe('9000.00');
});

test('income of other funds can be shared too, and only approved income up to the cutoff', function () {
    incomeOf($this->fees, $this->general, 3000);
    incomeOf($this->fees, $this->projects, 6000);
    incomeOf($this->fees, $this->projects, 500, status: 'pending');
    incomeOf($this->fees, $this->projects, 500, '2026-01-02');

    expect(sharingEqually([$this->fees]))->total_shared_income->toBe('9000.00');
});

test('expenses beyond the ticked general income still reduce the profit', function () {
    incomeOf($this->fees, $this->general, 1000);
    incomeOf($this->interest, $this->general, 5000);
    expenseOn($this->general, 3000);

    expect(sharingEqually([$this->fees]))->total_shared_income->toBe('0.00')->distributable_profit->toBe('3000.00');
});

test('an expense taken from shared income is not taken from the contributions paid back as well', function () {
    $contribution = $this->group->contributions()->forceCreate([
        'group_id' => $this->group->id, 'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $this->a->id,
        'contribution_number' => 'C-1', 'contribution_date' => '2025-03-01', 'total_amount' => 5000,
        'payment_method_id' => $this->group->paymentMethods()->value('id'), 'status' => 'approved',
    ]);
    $contribution->contributionItems()->forceCreate(['contribution_id' => $contribution->id, 'group_fund_id' => $this->projects->id, 'amount' => 5000]);
    incomeOf($this->fees, $this->projects, 1000);
    expenseOn($this->projects, 1500);

    // The income covers 1,000 of the expense, so only 500 comes off the contributions.
    $shareOut = sharingEqually([$this->fees], ['paid_funds' => [['fund_id' => $this->projects->id, 'amount' => 'remaining']]]);

    expect($shareOut)->total_shared_income->toBe('0.00')->total_other_entitlements->toBe('4500.00');
});

test('only members active at the cutoff get a share, whatever the profit rules', function () {
    $this->b->update(['membership_status' => 'suspended']);
    $late = addMemberTo($this->group, User::factory()->create());
    incomeOf($this->fees, $this->general, 1000);

    sharingEqually([$this->fees], ['minimum_shares' => 50]);

    expect(incomeShareOf($this->chairMember))->toBe('500.00')
        ->and(incomeShareOf($this->a))->toBe('500.00')
        ->and(incomeShareOf($this->b))->toBe('0.00')
        // Joined after the cutoff.
        ->and(incomeShareOf($late))->toBe('0.00');
});

test('cents left over follow the rounding setting', function (string $rounding, string $first, string $undistributed) {
    incomeOf($this->fees, $this->general, 100);

    $shareOut = sharingEqually([$this->fees], ['rounding' => $rounding]);

    expect(incomeShareOf($this->chairMember))->toBe($first)->and($shareOut->undistributed_income)->toBe($undistributed);
})->with([
    'largest remainder' => ['largest_remainder', '33.34', '0.00'],
    'retained' => ['retain', '33.33', '0.01'],
]);

test('income with no active member to receive it blocks approval', function () {
    incomeOf($this->fees, $this->general, 1000);
    // Everyone joined after the cutoff.
    $this->group->groupMembers()->update(['joined_at' => '2026-01-10']);

    expect(sharingEqually([$this->fees])->blockers[0])->toContain('no member was active');
});

test('the shared income is posted, reconciled and can be paid', function () {
    incomeOf($this->fees, $this->general, 900);
    $this->group->groupIncomes()->update(['status' => 'approved']);
    $shareOut = sharingEqually([$this->fees]);
    $this->patchJson(route('groups.share-outs.approve', [$this->group, $shareOut]))->assertOk();
    $this->patchJson(route('groups.share-outs.post', [$this->group, $shareOut]))->assertOk();

    $response = $this->getJson(route('groups.share-outs.show', [$this->group, $shareOut]))->assertOk();

    expect(collect($response->json('reconciliation.checks'))->pluck('ok')->all())->toBe([true, true, true, true, true])
        ->and($response->json('reconciliation.unpaid'))->toEqual(900);

    $this->postJson(route('groups.share-outs.payments.store', [$this->group, $shareOut]), [
        'member_share_out_id' => MemberShareOut::query()->where('group_member_id', $this->a->id)->value('id'), 'amount' => 300,
        'payment_method_id' => $this->group->paymentMethods()->value('id'), 'payment_date' => '2026-01-15',
    ])->assertCreated();

    $this->getJson(route('member-share-outs.index'))->assertJsonFragment(['shared_income' => 300, 'gross' => 300]);
});

test('an income type of another group cannot be ticked', function () {
    $other = createGroupFor(User::factory()->create(), ['name' => 'Other']);

    $this->actingAs($this->chair)->postJson(route('groups.share-outs.store', $this->group), [
        'financial_cycle_id' => $this->cycle->id,
        'settings' => shareOutSettings(['equal_income_categories' => [$other->incomeCategories()->value('id')]]),
    ])->assertJsonValidationErrors('settings.equal_income_categories.0');
});
