<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\FinePayment;
use App\Models\SettingManagement\MemberFine;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-15 09:00');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->treasurer = User::factory()->create();
    addMemberTo($this->group, $this->treasurer, ['Treasurer']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->other = addMemberTo($this->group, User::factory()->create());
    $this->group->groupMembers()->update(['joined_at' => '2024-01-01']);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    $this->product = createLoanProductFor($this->group, ['interest_rate' => 0]);

    foreach ([$this->member, $this->other] as $member) {
        app(RecordSharePurchase::class)->handle($this->group, $member, $this->chair, 10, Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 50000, null);
    }

    [, $this->loan] = app(RecordExistingLoan::class)->handle(
        $this->group, $this->product, $this->chair,
        ['group_member_id' => $this->member->id, 'requested_amount' => 300000, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2025-11-01'), Carbon::parse('2025-11-01'),
    );
    $this->fine = $this->group->memberFines()->forceCreate([
        'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $this->other->id,
        'fine_type_id' => $this->group->fineTypes()->create(['name' => 'Late', 'code' => 'LATE', 'default_amount' => 5000, 'status' => 'active'])->id,
        'fine_number' => 'FIN-1', 'reason' => 'Late', 'fine_date' => '2025-05-01', 'amount' => 5000, 'balance' => 5000, 'status' => 'pending', 'issued_by' => $this->chair->id,
    ]);
});

function preview(array $settings = []): ShareOut
{
    test()->actingAs(test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => test()->cycle->id, 'settings' => shareOutSettings($settings),
    ])->assertCreated();

    return ShareOut::query()->sole();
}

function step(string $action, ShareOut $shareOut, array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->chair)->patchJson(route("groups.share-outs.{$action}", [test()->group, $shareOut]), $data);
}

/**
 * @return array{0: int, 1: int, 2: int} share returns, loan offsets and fine offsets recorded
 */
function recorded(): array
{
    return [
        MemberShareTransaction::query()->whereNotNull('member_share_out_id')->count(),
        LoanRepayment::query()->whereNotNull('member_share_out_id')->count(),
        FinePayment::query()->whereNotNull('member_share_out_id')->count(),
    ];
}

function repayCash(Loan $loan, int $amount): void
{
    $id = test()->actingAs(test()->chair)->postJson(route('loan-repayments.store'), [
        'group_id' => test()->group->id, 'loan_id' => $loan->id, 'payment_method_id' => test()->group->paymentMethods()->value('id'),
        'payment_date' => '2026-01-15', 'amount' => $amount,
    ])->assertCreated()->json('data.id');

    test()->patchJson(route('loan-repayments.approve', $id))->assertOk();
}

test('approving records nothing, posting records everything once, and only then can members be paid', function () {
    $shareOut = preview();
    $row = $shareOut->memberShareOuts()->where('group_member_id', $this->member->id)->sole();
    $pay = fn () => $this->postJson(route('groups.share-outs.payments.store', [$this->group, $shareOut]), [
        'member_share_out_id' => $row->id, 'amount' => 200000,
        'payment_method_id' => $this->group->paymentMethods()->value('id'), 'payment_date' => '2026-01-15',
    ]);

    step('post', $shareOut)->assertUnprocessable();
    step('approve', $shareOut)->assertOk();

    expect(recorded())->toBe([0, 0, 0])->and($shareOut->refresh())->status->toBe('approved')->posted_at->toBeNull();
    $pay()->assertUnprocessable();

    step('post', $shareOut)->assertOk();

    expect(recorded())->toBe([2, 1, 1])
        ->and($shareOut->refresh())->status->toBe('posted')->payout_status->toBe('unpaid')->posted_by->toBe($this->chair->id)
        ->and($this->loan->refresh()->outstanding_balance)->toBe('0.00');

    step('post', $shareOut)->assertUnprocessable();

    expect(recorded())->toBe([2, 1, 1]);

    $pay()->assertCreated();

    expect($shareOut->refresh()->payout_status)->toBe('partial')
        ->and($shareOut->events()->pluck('action')->all())->toBe(['previewed', 'approved', 'posted']);
});

test('a preview that went out of date becomes a draft instead of being approved', function () {
    $shareOut = preview();
    repayCash($this->loan, 1000);

    $this->getJson(route('groups.share-outs.show', [$this->group, $shareOut]))->assertJsonPath('is_stale', true);
    step('approve', $shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($shareOut->refresh()->status)->toBe('draft')->and($shareOut->events()->pluck('action')->last())->toBe('invalidated');

    $this->putJson(route('groups.share-outs.update', [$this->group, $shareOut]))->assertOk();

    expect($shareOut->refresh()->status)->toBe('previewed');
    step('approve', $shareOut)->assertOk();
});

test('an approved share out cannot be recalculated or deleted, and keeps what was approved', function () {
    $shareOut = preview();
    step('approve', $shareOut)->assertOk();
    $this->group->shareOutConfiguration()->create(['settings' => shareOutSettings(['profit_method' => 'equal']), 'saved_by' => $this->chair->id]);

    $this->putJson(route('groups.share-outs.update', [$this->group, $shareOut]))->assertUnprocessable();
    $this->deleteJson(route('groups.share-outs.destroy', [$this->group, $shareOut]))->assertUnprocessable();

    expect($shareOut->refresh()->approved_snapshot['settings']['profit_method'])->toBe('paid_shares');
});

test('a repayment after approval that still leaves room does not change what is posted', function () {
    // The loan is 300,000 and 500,000 of capital covers it; 100,000 is approved to be deducted.
    $shareOut = preview(['offset_limit' => 'fixed', 'offset_value' => 100000]);
    step('approve', $shareOut)->assertOk();
    repayCash($this->loan, 150000);

    step('post', $shareOut)->assertOk();

    expect($this->loan->refresh()->outstanding_balance)->toBe('50000.00');
});

test('nothing is posted and the difference is kept when an approved amount no longer fits', function (Closure $change, string $difference) {
    $shareOut = preview();
    step('approve', $shareOut)->assertOk();
    $change($this);

    step('post', $shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect(recorded())->toBe([0, 0, 0])
        ->and($shareOut->refresh()->status)->toBe('approved')
        ->and($shareOut->discrepancies)->toHaveCount(1)
        ->and($shareOut->discrepancies[0])->toContain($difference);

    step('withdraw', $shareOut, ['reason' => 'Records changed'])->assertOk();

    expect($shareOut->refresh())->status->toBe('draft')->approved_by->toBeNull()->approved_snapshot->toBeNull()->discrepancies->toBeNull();
})->with([
    'the loan was partly repaid' => [fn ($test) => repayCash($test->loan, 1000), 'loan that can now take 299,000.00'],
    'the fine was waived' => [fn ($test) => MemberFine::query()->whereKey($test->fine->id)->update(['status' => 'waived', 'balance' => 0]), 'fine that now owes 0.00'],
    'shares were returned' => [fn ($test) => $test->postJson(route('groups.shares.adjustments.store', [$test->group, MemberShareTransaction::query()->where('group_member_id', $test->other->id)->sole()]), [
        'type' => 'return', 'number_of_shares' => 1, 'transaction_date' => '2026-01-15',
        'payment_method_id' => $test->group->paymentMethods()->value('id'), 'reason' => 'Asked',
    ])->assertCreated(), 'from a purchase with 9 left'],
]);

test('approving, posting and withdrawing need an approver role', function (string $action, string $status) {
    $shareOut = preview(['approver_roles' => ['Chairperson']]);

    if ($status === 'approved') {
        step('approve', $shareOut)->assertOk();
    }

    step($action, $shareOut, ['reason' => 'x'], $this->treasurer)->assertForbidden();
    step($action, $shareOut, ['reason' => 'x'], $this->plain)->assertForbidden();

    expect($shareOut->refresh()->status)->toBe($status);
})->with([
    'approve' => ['approve', 'previewed'],
    'post' => ['post', 'approved'],
    'withdraw' => ['withdraw', 'approved'],
]);

test('withdrawing needs a reason, which is kept', function () {
    $shareOut = preview();
    step('approve', $shareOut)->assertOk();

    step('withdraw', $shareOut)->assertUnprocessable()->assertJsonValidationErrors('reason');
    step('withdraw', $shareOut, ['reason' => 'Wrong pool'])->assertOk();

    expect($shareOut->events()->latest('id')->first())->action->toBe('withdrawn')->note->toBe('Wrong pool');
});

test('carried-forward shares wait until an earlier approved share out is posted', function () {
    step('approve', preview())->assertOk();
    $next = FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2, 'start_date' => '2026-01-01', 'end_date' => '2026-01-10']);

    $this->postJson(route('groups.share-outs.store', $this->group), [
        'financial_cycle_id' => $next->id, 'settings' => shareOutSettings(['cutoff_date' => '2026-01-10', 'capital_scope' => 'all_held']),
    ])->assertCreated();

    expect(ShareOut::query()->where('financial_cycle_id', $next->id)->sole()->blockers[0])->toContain('not posted');
});

test('share outs settled under the old statuses become posted', function () {
    $make = fn (int $cycle, array $values) => ShareOut::factory()->create([
        'group_id' => $this->group->id,
        'financial_cycle_id' => FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => $cycle])->id,
        ...$values,
    ]);
    $approved = $make(2, ['status' => 'approved', 'approved_at' => '2025-12-22 10:00:00']);
    $completed = $make(3, ['status' => 'completed']);
    $draft = $make(4, ['status' => 'draft']);
    $calculated = $make(5, ['status' => 'draft', 'fingerprint' => 'abc']);

    (require database_path('migrations/2026_11_29_224231_convert_share_out_statuses.php'))->up();

    expect($approved->refresh())->status->toBe('posted')->payout_status->toBe('unpaid')->posted_at->not->toBeNull()
        ->and($completed->refresh())->status->toBe('posted')->payout_status->toBe('paid')
        ->and($draft->refresh()->status)->toBe('draft')
        ->and($calculated->refresh()->status)->toBe('previewed');
});
