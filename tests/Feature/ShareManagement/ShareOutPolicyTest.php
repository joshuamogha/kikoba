<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\LoanManagement\Loan;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-15 09:00');
    $this->loanProduct = null;
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->treasurer = User::factory()->create();
    $this->treasurerMember = addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    [$this->a, $this->b, $this->c] = array_map(fn () => addMemberTo($this->group, User::factory()->create()), range(1, 3));
    $this->group->groupMembers()->update(['joined_at' => '2024-01-01']);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
});

function paidShares($member, int $shares, string $date = '2025-01-01', ?string $month = null, int $price = 50000): MemberShareTransaction
{
    return app(RecordSharePurchase::class)->handle(
        test()->group, $member, test()->chair, $shares, Carbon::parse($date), Carbon::parse($month ?? $date)->startOfMonth(), null, $price, null,
    )[0];
}

function interestFreeLoan($member, int $amount, string $date = '2025-11-01'): Loan
{
    $product = test()->loanProduct ??= createLoanProductFor(test()->group, ['interest_rate' => 0]);

    return app(RecordExistingLoan::class)->handle(
        test()->group, $product, test()->chair,
        ['group_member_id' => $member->id, 'requested_amount' => $amount, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse($date), Carbon::parse($date),
    )[1];
}

function calculateWith(array $settings = [], ?User $as = null, array $extra = [], ?FinancialCycle $cycle = null)
{
    return test()->actingAs($as ?? test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => ($cycle ?? test()->cycle)->id,
        'settings' => shareOutSettings($settings),
        ...$extra,
    ]);
}

function shared(array $settings = [], ?int $surplus = null): ShareOut
{
    calculateWith($surplus === null ? $settings : ['manual_surplus' => $surplus, 'manual_surplus_reason' => 'Audited books', ...$settings])->assertCreated();

    return ShareOut::query()->latest('id')->firstOrFail();
}

function figures(ShareOut $shareOut, $member): MemberShareOut
{
    return $shareOut->memberShareOuts()->where('group_member_id', $member->id)->firstOrFail();
}

function approveAs(ShareOut $shareOut, ?User $user = null)
{
    return test()->actingAs($user ?? test()->chair)->patchJson(route('groups.share-outs.approve', [test()->group, $shareOut]));
}

function approveAndPostAs(ShareOut $shareOut): void
{
    approveAs($shareOut)->assertOk();
    test()->patchJson(route('groups.share-outs.post', [test()->group, $shareOut]))->assertOk();
}

function payOut(ShareOut $shareOut, $member, int $amount)
{
    return test()->actingAs(test()->chair)->postJson(route('groups.share-outs.payments.store', [test()->group, $shareOut]), [
        'member_share_out_id' => figures($shareOut, $member)->id, 'amount' => $amount,
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'payment_date' => '2026-01-15',
    ]);
}

test('903 shares: the capital policy and a loan deduction decide what a member with 28 shares receives', function (string $policy, array $expected, int $sharesLeft) {
    paidShares($this->a, 28);
    paidShares($this->b, 875);
    $loan = interestFreeLoan($this->a, 300000);

    $shareOut = shared(['capital_policy' => $policy], 4515000);

    expect(figures($shareOut, $this->a))
        ->profit_amount->toBe('140000.00')
        ->share_value->toBe($expected['returned'])
        ->capital_carried->toBe($expected['carried'])
        ->loan_deduction->toBe($expected['deducted'])
        ->net_payable->toBe($expected['net']);
    expect($shareOut->undistributed_profit)->toBe('0.00')->and($shareOut->blockers)->toBe([]);

    $cash = app(BuildCashReconciliation::class)->handle($this->group, null, null, null)['balance'];

    approveAndPostAs($shareOut);

    expect($loan->refresh()->outstanding_balance)->toBe($expected['debt'])
        ->and(app(RecordSharePurchase::class)->heldIn($this->a, Carbon::parse('2025-01-01')))->toBe(28)
        ->and((int) $this->a->memberShareTransactions()->holdings()->sum(MemberShareTransaction::signed('number_of_shares')))->toBe($sharesLeft)
        ->and(app(BuildCashReconciliation::class)->handle($this->group, null, null, null)['balance'])->toBe($cash);
})->with([
    'capital returned' => ['return_all', ['returned' => '1400000.00', 'carried' => '0.00', 'deducted' => '300000.00', 'net' => '1240000.00', 'debt' => '0.00'], 0],
    'capital carried forward' => ['carry_forward', ['returned' => '0.00', 'carried' => '1400000.00', 'deducted' => '140000.00', 'net' => '0.00', 'debt' => '160000.00'], 28],
]);

test('a percentage of capital is returned in whole shares and the rest carried forward', function () {
    paidShares($this->a, 28);

    $row = figures(shared(['capital_policy' => 'percentage', 'capital_percentage' => 33], 0), $this->a);

    // 33% of 28 shares is 9.24, so 9 shares go back.
    expect($row)->share_value->toBe('450000.00')->capital_carried->toBe('950000.00');
});

test('equal sharing ignores the number of shares and no profit sharing still returns capital', function () {
    paidShares($this->a, 28);
    paidShares($this->b, 2);

    $equal = shared(['profit_method' => 'equal', 'minimum_shares' => 1], 100000);

    expect(figures($equal, $this->a)->profit_amount)->toBe('50000.00')->and(figures($equal, $this->b)->profit_amount)->toBe('50000.00');

    $this->putJson(route('groups.share-outs.update', [$this->group, $equal]), ['settings' => shareOutSettings(['profit_method' => 'none'])])->assertOk();

    expect(figures($equal, $this->a))->profit_amount->toBe('0.00')->share_value->toBe('1400000.00');
});

test('share-days weigh a share by the days it was held, up to and including the cutoff', function () {
    paidShares($this->a, 10, '2025-01-01');
    paidShares($this->b, 10, '2025-07-01');
    paidShares($this->c, 10, '2025-12-31');
    paidShares($this->treasurerMember, 10, '2026-01-01');

    $shareOut = shared(['profit_method' => 'share_days'], 550000);

    expect(figures($shareOut, $this->a)->profit_weight)->toBe(3650)
        ->and(figures($shareOut, $this->b)->profit_weight)->toBe(1840)
        ->and(figures($shareOut, $this->c)->profit_weight)->toBe(10)
        ->and($shareOut->memberShareOuts()->where('group_member_id', $this->treasurerMember->id)->value('share_value') ?? 0)->toEqual(0);
});

test('returned shares stop earning share-days on the day of the return', function () {
    $purchase = paidShares($this->a, 10, '2025-01-01');
    $this->actingAs($this->chair)->postJson(route('groups.shares.adjustments.store', [$this->group, $purchase]), [
        'type' => 'return', 'number_of_shares' => 5, 'transaction_date' => '2025-07-01',
        'payment_method_id' => $this->group->paymentMethods()->value('id'), 'reason' => 'Asked',
    ])->assertCreated();

    // 10 shares for 365 days, less 5 shares for the 184 days from 1 July.
    expect(figures(shared(['profit_method' => 'share_days'], 1000), $this->a)->profit_weight)->toBe(2730);
});

function averaged(array $overrides = []): array
{
    return ['profit_method' => 'average_monthly_shares', 'averaging_months' => 9, 'grace_days' => 0, 'later_months' => 'excluded', ...$overrides];
}

test('the average of the first nine months decides profit while later shares still count as capital', function () {
    foreach (range(1, 12) as $month) {
        $date = sprintf('2025-%02d-05', $month);
        paidShares($this->a, $month <= 9 ? 20 : 40, $date, price: 5000);
        paidShares($this->b, 20, $date, price: 5000);
        paidShares($this->c, $month <= 9 ? 10 : 40, $date, price: 5000);
    }
    paidShares($this->treasurerMember, 40, '2025-10-05', price: 5000);

    $shareOut = shared(averaged(), 1500000);

    expect(figures($shareOut, $this->a))->profit_amount->toBe('600000.00')->share_value->toBe('1500000.00')
        ->and(figures($shareOut, $this->b))->profit_amount->toBe('600000.00')->share_value->toBe('1200000.00')
        ->and(figures($shareOut, $this->c))->profit_amount->toBe('300000.00')->share_value->toBe('1050000.00')
        // Joined late: capital only.
        ->and(figures($shareOut, $this->treasurerMember))->profit_amount->toBe('0.00')->share_value->toBe('200000.00')
        ->and(figures($shareOut, $this->a)->breakdown['qualifying_shares'])->toEqual(20);
});

test('a share counts towards the average only when its month and its payment are inside the window', function (string $paidOn, string $month, int $weight) {
    paidShares($this->a, 10, $paidOn, $month);

    expect(figures(shared(averaged(['grace_days' => 5]), 1000), $this->a)->profit_weight)->toBe($weight);
})->with([
    'paid on the last grace day' => ['2025-10-05', '2025-09-01', 10],
    'paid a day too late' => ['2025-10-06', '2025-09-01', 0],
    'backdated to month 3 but paid in month 11' => ['2025-11-10', '2025-03-01', 0],
    'for month 10' => ['2025-09-20', '2025-10-01', 0],
]);

test('the average method cannot count carried-forward shares or more months than the cycle has', function () {
    calculateWith(averaged(['share_scope' => 'carried_forward']))->assertJsonValidationErrors('settings.share_scope');
    calculateWith(averaged(['averaging_months' => 13]))->assertJsonValidationErrors('settings.averaging_months');
});

test('later months count what was bought up to the average of the first months', function () {
    foreach (range(1, 9) as $month) {
        paidShares($this->a, 30, sprintf('2025-%02d-05', $month), price: 5000);
    }
    foreach ([10 => 20, 11 => 40, 12 => 30] as $month => $shares) {
        paidShares($this->a, $shares, "2025-{$month}-05", price: 5000);
    }
    // Joined in month 10: the average of the first months is nothing, so later months add nothing.
    paidShares($this->b, 40, '2025-10-05', price: 5000);

    $row = figures(shared(averaged(['later_months' => 'capped']), 1000), $this->a);

    // 270 in the first nine months, then 20 (below the average), 30 (40 capped) and 30.
    expect($row->breakdown['qualifying_shares'])->toEqual(30)
        ->and($row->breakdown['counted_shares'])->toEqual(350)
        ->and(collect($row->breakdown['later_months'])->pluck('counted')->all())->toEqual([20, 30, 30])
        ->and($row)->number_of_shares->toBe(360)->share_value->toBe('1800000.00')->profit_amount->toBe('1000.00')
        ->and(MemberShareOut::query()->where('group_member_id', $this->b->id)->value('profit_amount'))->toEqual(0);
});

test('an average with a fraction is shared exactly', function () {
    // Both average 10 / 9 over nine months; only the first buys later, and is capped at that average.
    paidShares($this->a, 10, '2025-01-05');
    paidShares($this->a, 5, '2025-10-05');
    paidShares($this->b, 10, '2025-01-05');

    $shareOut = shared(averaged(['later_months' => 'capped']), 19000);

    // Weights 10 + 10/9 and 10, that is 100 to 90.
    expect(figures($shareOut, $this->a)->profit_amount)->toBe('10000.00')
        ->and(figures($shareOut, $this->b)->profit_amount)->toBe('9000.00');
});

test('a later month paid after its grace days or starting after the cutoff is not counted', function () {
    paidShares($this->a, 90, '2025-01-05');
    paidShares($this->a, 5, '2025-11-10', '2025-10-01');
    paidShares($this->a, 5, '2025-11-05', '2025-11-01');
    paidShares($this->a, 5, '2025-11-05', '2025-12-01');

    $row = figures(shared(averaged(['later_months' => 'capped', 'cutoff_date' => '2025-11-30']), 1000), $this->a);

    expect($row->breakdown['counted_shares'])->toEqual(95);
});

test('the choice for later months must be made with the average method', function () {
    calculateWith(['profit_method' => 'average_monthly_shares', 'averaging_months' => 9, 'grace_days' => 0])
        ->assertJsonValidationErrors('settings.later_months');
});

test('a member excluded from profit keeps their capital', function () {
    paidShares($this->a, 28);
    paidShares($this->b, 2);
    paidShares($this->c, 10);
    $this->c->update(['membership_status' => 'suspended']);

    $shareOut = shared(['minimum_shares' => 5], 100000);

    expect(figures($shareOut, $this->a)->profit_amount)->toBe('100000.00')
        ->and(figures($shareOut, $this->b))->profit_amount->toBe('0.00')->share_value->toBe('100000.00')
        ->and(figures($shareOut, $this->c))->profit_amount->toBe('0.00')->share_value->toBe('500000.00');
});

test('the reserve is taken first and the pool from what remains', function () {
    paidShares($this->a, 10);

    $shareOut = shared(['reserve_policy' => 'percentage', 'reserve_value' => 10, 'pool_policy' => 'percentage', 'pool_value' => 50], 1000000);

    expect($shareOut)->reserve_amount->toBe('100000.00')->distributable_profit->toBe('450000.00');
});

test('a pool that cannot be shared out blocks approval and says why', function (array $settings, int $shares, string $reason) {
    paidShares($this->a, $shares);

    $shareOut = shared($settings, 1000);

    expect($shareOut->blockers[0])->toContain($reason);
    approveAs($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($shareOut->refresh()->status)->toBe(ShareOut::PREVIEWED);
})->with([
    'more than the surplus' => [['pool_policy' => 'fixed', 'pool_value' => 1001], 10, 'more than'],
    'nobody qualifies' => [['minimum_shares' => 50], 10, 'no eligible member'],
    'fixed price differs from the price paid' => [['share_valuation' => 'fixed', 'fixed_share_price' => 40000], 10, 'not at the fixed price'],
]);

test('the rounding remainder can be kept as undistributed', function () {
    foreach ([$this->a, $this->b, $this->c] as $member) {
        paidShares($member, 1);
    }

    $shareOut = shared(['rounding' => 'retain'], 100);

    expect(figures($shareOut, $this->a)->profit_amount)->toBe('33.33')->and($shareOut->undistributed_profit)->toBe('0.01');
});

test('the loan settings decide how much is deducted and from which loan', function (array $settings, string $older, string $newer) {
    paidShares($this->a, 10);
    $first = interestFreeLoan($this->a, 100000, '2025-10-01');
    $second = interestFreeLoan($this->a, 300000, '2025-11-01');

    approveAndPostAs(shared($settings, 0));

    expect($first->refresh()->outstanding_balance)->toBe($older)->and($second->refresh()->outstanding_balance)->toBe($newer);
})->with([
    'oldest first up to a fixed amount' => [['offset_limit' => 'fixed', 'offset_value' => 150000], '0.00', '250000.00'],
    'largest first' => [['loan_order' => 'largest_first', 'offset_limit' => 'fixed', 'offset_value' => 150000], '100000.00', '150000.00'],
    'a percentage of what the member is due' => [['offset_limit' => 'percentage', 'offset_value' => 20], '0.00', '300000.00'],
    'carried forward' => [['loan_policy' => 'carry_forward'], '100000.00', '300000.00'],
    'a part of the loan that is not owed' => [['loan_components' => ['interest', 'penalty']], '100000.00', '300000.00'],
]);

test('when loans must be repaid first the entitlement is kept but cannot be paid', function () {
    paidShares($this->a, 10);
    paidShares($this->b, 10);
    interestFreeLoan($this->a, 100000);
    $shareOut = shared(['loan_policy' => 'require_repayment'], 0);
    approveAndPostAs($shareOut);

    expect(figures($shareOut, $this->a))->net_payable->toBe('500000.00')->blocked_reason->toContain('repaid');
    payOut($shareOut, $this->a, 500000)->assertUnprocessable()->assertJsonValidationErrors('amount');
});

test('part payments can be switched off', function () {
    paidShares($this->a, 10);
    $shareOut = shared(['allow_partial_payouts' => false], 0);
    approveAndPostAs($shareOut);

    payOut($shareOut, $this->a, 100)->assertUnprocessable()->assertJsonValidationErrors('amount');
    payOut($shareOut, $this->a, 500000)->assertCreated();
});

test('a share out cannot be calculated without choosing the settings', function () {
    $this->actingAs($this->chair)
        ->postJson(route('groups.share-outs.store', $this->group), ['financial_cycle_id' => $this->cycle->id])
        ->assertJsonValidationErrors('settings');
});

test('a template is saved only when asked and changing it leaves an approved share out alone', function () {
    paidShares($this->a, 10);
    shared([], 0);
    expect($this->group->shareOutConfiguration()->count())->toBe(0);

    $this->putJson(route('groups.share-outs.update', [$this->group, ShareOut::query()->sole()]), ['settings' => shareOutSettings(), 'save_as_template' => true])->assertOk();
    approveAs(ShareOut::query()->sole())->assertOk();
    $this->group->shareOutConfiguration()->sole()->update(['settings' => shareOutSettings(['profit_method' => 'equal'])]);

    expect($this->group->refresh()->shareOutConfiguration->settings['profit_method'])->toBe('equal')
        ->and(ShareOut::query()->sole()->settings['profit_method'])->toBe('paid_shares');
});

test('each group keeps its own template', function () {
    $other = createGroupFor(User::factory()->create(), ['name' => 'Other']);
    $other->shareOutConfiguration()->create(['settings' => shareOutSettings(['profit_method' => 'equal']), 'saved_by' => $this->chair->id]);
    paidShares($this->a, 10);

    calculateWith(extra: ['save_as_template' => true])->assertCreated();

    expect($this->group->shareOutConfiguration->settings['profit_method'])->toBe('paid_shares')
        ->and($other->shareOutConfiguration->settings['profit_method'])->toBe('equal');
});

test('only leaders enter the surplus by hand, save the template or change who approves', function () {
    $this->group->shareOutConfiguration()->create(['settings' => shareOutSettings(), 'saved_by' => $this->chair->id]);

    calculateWith(['manual_surplus' => 5, 'manual_surplus_reason' => 'x'], $this->treasurer)->assertJsonValidationErrors('settings.manual_surplus');
    calculateWith([], $this->treasurer, ['save_as_template' => true])->assertJsonValidationErrors('save_as_template');
    calculateWith(['separate_approver' => true], $this->treasurer)->assertJsonValidationErrors('settings.separate_approver');
    calculateWith([], $this->treasurer)->assertCreated();
});

test('the chosen roles decide who prepares and approves', function () {
    paidShares($this->a, 10);

    calculateWith(['preparer_roles' => ['Chairperson']], $this->treasurer)->assertJsonValidationErrors('settings.preparer_roles');
    calculateWith(['approver_roles' => ['Chairperson'], 'separate_approver' => true])->assertCreated();
    $shareOut = ShareOut::query()->sole();

    approveAs($shareOut, $this->treasurer)->assertForbidden();
    approveAs($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');
    expect($shareOut->refresh()->status)->toBe(ShareOut::PREVIEWED);
});

test('capital carried forward is settled once, by the cycle that returns it', function () {
    paidShares($this->a, 10, '2024-03-01');
    $first = FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 0, 'start_date' => '2024-01-01', 'end_date' => '2024-12-31']);
    MemberShareTransaction::query()->update(['financial_cycle_id' => $first->id]);
    calculateWith(['cutoff_date' => '2024-12-31', 'capital_policy' => 'carry_forward'], cycle: $first)->assertCreated();
    approveAndPostAs(ShareOut::query()->sole());
    paidShares($this->a, 5, '2025-03-01');

    $second = shared(['capital_scope' => 'all_held', 'share_scope' => 'carried_forward'], 0);

    expect(figures($second, $this->a))->number_of_shares->toBe(15)->share_value->toBe('750000.00')->profit_weight->toBe(15);
});

test('carried-forward shares are blocked after an older share out that recorded no returns', function () {
    paidShares($this->a, 10);
    ShareOut::factory()->posted()->create(['group_id' => $this->group->id, 'financial_cycle_id' => FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2])->id])
        ->update(['total_share_value' => 500]);

    expect(shared(['capital_scope' => 'all_held'], 0)->blockers[0])->toContain('counted twice');
});
