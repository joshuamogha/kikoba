<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\FinePayment;
use App\Models\PaymentManagement\PaymentTransaction;
use App\Models\SettingManagement\MemberFine;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-05');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    $this->product = createLoanProductFor($this->group);
});

function buyCycleShares($member, int $shares): void
{
    $date = Carbon::parse('2025-03-01');

    app(RecordSharePurchase::class)->handle(test()->group, $member, test()->chair, $shares, $date, $date, null, 10000, null);
}

/**
 * A three month loan at 5% a month, so 100,000 is paid back as 115,000.
 */
function lend($member, int $amount, string $date): Loan
{
    return app(RecordExistingLoan::class)->handle(
        test()->group, test()->product, test()->chair,
        ['group_member_id' => $member->id, 'requested_amount' => $amount, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse($date), Carbon::parse($date),
    )[1];
}

function repayLoan(Loan $loan, int $amount, string $date): int
{
    $id = test()->actingAs(test()->chair)->postJson(route('loan-repayments.store'), [
        'group_id' => test()->group->id, 'loan_id' => $loan->id, 'payment_method_id' => test()->group->paymentMethods()->value('id'),
        'payment_date' => $date, 'amount' => $amount,
    ])->assertCreated()->json('data.id');

    test()->patchJson(route('loan-repayments.approve', $id))->assertOk();

    return $id;
}

function draftShareOut(): ShareOut
{
    test()->actingAs(test()->chair)
        ->postJson(route('groups.share-outs.store', test()->group), ['financial_cycle_id' => test()->cycle->id, 'settings' => shareOutSettings()])
        ->assertCreated();

    return ShareOut::query()->sole();
}

function approve(ShareOut $shareOut)
{
    return test()->actingAs(test()->chair)->patchJson(route('groups.share-outs.approve', [test()->group, $shareOut]));
}

function approveAndPost(ShareOut $shareOut): void
{
    approve($shareOut)->assertOk();
    test()->patchJson(route('groups.share-outs.post', [test()->group, $shareOut]))->assertOk();
}

function rowOf($member): MemberShareOut
{
    return MemberShareOut::query()->where('group_member_id', $member->id)->sole();
}

function payMember(ShareOut $shareOut, MemberShareOut $row, int $amount)
{
    return test()->actingAs(test()->chair)->postJson(route('groups.share-outs.payments.store', [test()->group, $shareOut]), [
        'member_share_out_id' => $row->id, 'amount' => $amount,
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'payment_date' => today()->toDateString(),
    ]);
}

function groupCash(): float
{
    return app(BuildCashReconciliation::class)->handle(test()->group, null, null, null)['balance'];
}

test('a loan from an earlier cycle is owed as it stood at the cutoff', function () {
    buyCycleShares($this->member, 20);
    $old = lend($this->member, 100000, '2024-12-01');
    lend($this->member, 50000, '2026-01-02');
    repayLoan($old, 15000, '2025-02-01');

    draftShareOut();

    expect(rowOf($this->member))
        ->outstanding_loan->toBe('100000.00')
        ->loan_deduction->toBe('100000.00')
        // 200,000 of shares and the 5,000 of interest in that repayment, less the loan.
        ->net_payable->toBe('105000.00');
});

test('a repayment made after the cutoff lowers the deduction so the loan is not overpaid', function () {
    buyCycleShares($this->member, 20);
    $loan = lend($this->member, 100000, '2025-11-10');
    repayLoan($loan, 40000, '2026-01-03');

    draftShareOut();

    expect(rowOf($this->member))->loan_deduction->toBe('75000.00');
});

test('late penalties count only on installments due before the cutoff', function () {
    $this->group->ensureGroupSetting()->update(['late_payment_penalty_value' => 5000]);
    buyCycleShares($this->member, 20);
    $loan = lend($this->member, 100000, '2025-11-10');
    $this->travelTo('2026-06-01');
    $this->artisan('loans:mark-overdue');

    draftShareOut();

    // One installment was due in 2025, the other two in 2026.
    expect($loan->refresh()->outstanding_balance)->toBe('130000.00')
        ->and(rowOf($this->member))->loan_deduction->toBe('120000.00');
});

test('approving records the deduction as non-cash repayments on the oldest loans first', function () {
    buyCycleShares($this->member, 15);
    $newer = lend($this->member, 50000, '2025-12-01');
    $older = lend($this->member, 100000, '2025-11-10');
    $shareOut = draftShareOut();
    $cashBefore = groupCash();
    $transactions = PaymentTransaction::query()->count();

    approveAndPost($shareOut);

    expect($older->refresh())->outstanding_balance->toBe('0.00')->status->toBe('completed')
        ->and($newer->refresh())->outstanding_balance->toBe('22500.00')
        ->and(LoanRepayment::query()->orderBy('id')->pluck('amount')->all())->toBe(['115000.00', '35000.00'])
        ->and(LoanRepayment::query()->whereNotNull('payment_method_id')->count())->toBe(0)
        ->and(PaymentTransaction::query()->count())->toBe($transactions)
        ->and(groupCash())->toBe($cashBefore)
        ->and(rowOf($this->member))->net_payable->toBe('0.00')->status->toBe('paid');

    test()->patchJson(route('groups.share-outs.post', [test()->group, $shareOut]))->assertUnprocessable();

    expect(LoanRepayment::query()->count())->toBe(2);
});

test('approval is refused and nothing is recorded when a loan changed after the calculation', function () {
    buyCycleShares($this->member, 20);
    $loan = lend($this->member, 100000, '2025-11-10');
    $shareOut = draftShareOut();
    repayLoan($loan, 40000, '2026-01-05');

    approve($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($shareOut->refresh()->status)->toBe(ShareOut::DRAFT)
        ->and(LoanRepayment::query()->whereNotNull('member_share_out_id')->count())->toBe(0)
        ->and($loan->refresh()->outstanding_balance)->toBe('75000.00');
});

test('a share out deduction cannot be edited or deleted', function () {
    buyCycleShares($this->member, 20);
    $loan = lend($this->member, 100000, '2025-11-10');
    approveAndPost(draftShareOut());
    $offset = LoanRepayment::query()->sole();

    $this->putJson(route('loan-repayments.update', $offset), [
        'group_id' => $this->group->id, 'payment_method_id' => $this->group->paymentMethods()->value('id'),
        'payment_date' => '2026-01-05', 'amount' => 1000,
    ])->assertUnprocessable();
    $this->deleteJson(route('loan-repayments.destroy', $offset))->assertUnprocessable();

    $this->assertModelExists($offset);
    expect($offset->refresh()->amount)->toBe('115000.00')->and($loan->refresh()->outstanding_balance)->toBe('0.00');

    $this->getJson(route('loan-repayments.index', ['group_id' => $this->group->id]))
        ->assertJsonPath('data.0.is_share_out_offset', true)
        ->assertJsonPath('data.0.payment_method', null);
});

test('a share out payment is logged as a payment transaction', function () {
    buyCycleShares($this->member, 20);
    $shareOut = draftShareOut();
    approveAndPost($shareOut);

    payMember($shareOut, rowOf($this->member), 200000)->assertCreated();

    $transaction = PaymentTransaction::query()->where('transaction_type', 'share_out_payment')->sole();

    expect($transaction)->amount->toBe('200000.00')->group_member_id->toBe($this->member->id)
        ->and(groupCash())->toBe(0.0);
});

test('a payment the group has no cash for is refused', function () {
    buyCycleShares($this->member, 20);
    lend($this->group->groupMembers()->whereKeyNot($this->member->id)->sole(), 150000, '2025-11-10');
    $shareOut = draftShareOut();
    approveAndPost($shareOut);

    payMember($shareOut, rowOf($this->member), 50001)->assertUnprocessable()->assertJsonValidationErrors('amount');

    expect(rowOf($this->member)->amount_paid)->toBe('0.00')
        ->and(PaymentTransaction::query()->where('transaction_type', 'share_out_payment')->count())->toBe(0);

    payMember($shareOut, rowOf($this->member), 50000)->assertCreated();
});

function fineFor($member, int $amount, string $date): MemberFine
{
    $type = test()->group->fineTypes()->firstOrCreate(['code' => 'LATE'], ['name' => 'Late', 'default_amount' => $amount, 'status' => 'active']);

    return test()->group->memberFines()->forceCreate([
        'financial_cycle_id' => test()->cycle->id, 'group_member_id' => $member->id, 'fine_type_id' => $type->id,
        'fine_number' => 'FIN-'.uniqid(), 'reason' => 'Late', 'fine_date' => $date, 'amount' => $amount, 'balance' => $amount,
        'status' => 'pending', 'issued_by' => test()->chair->id,
    ]);
}

test('fines are deducted after loans and recorded as paid without moving cash', function () {
    buyCycleShares($this->member, 13);
    lend($this->member, 100000, '2025-11-10');
    $newer = fineFor($this->member, 10000, '2025-08-01');
    $older = fineFor($this->member, 10000, '2024-08-01');
    fineFor($this->member, 10000, '2026-01-02');
    $shareOut = draftShareOut();

    // 130,000 of shares pays the 115,000 loan, leaving 15,000 for the 20,000 of fines owed at the cutoff.
    expect(rowOf($this->member))
        ->outstanding_fines->toBe('20000.00')
        ->fine_deduction->toBe('15000.00')
        ->net_payable->toBe('0.00');

    $cashBefore = groupCash();
    $transactions = PaymentTransaction::query()->count();

    approveAndPost($shareOut);

    expect($older->refresh())->status->toBe('paid')->balance->toBe('0.00')
        ->and($newer->refresh())->status->toBe('partial')->balance->toBe('5000.00')
        ->and(FinePayment::query()->whereNotNull('member_share_out_id')->whereNull('payment_method_id')->count())->toBe(2)
        ->and(PaymentTransaction::query()->count())->toBe($transactions)
        ->and(groupCash())->toBe($cashBefore);

    $this->getJson(route('fine-payments.index', ['group_id' => $this->group->id]))
        ->assertJsonPath('data.0.payment_method', 'Share-out deduction');
});

test('approval is refused when a fine changed after the calculation', function () {
    buyCycleShares($this->member, 13);
    $fine = fineFor($this->member, 10000, '2025-08-01');
    $shareOut = draftShareOut();
    $fine->applyPayment(4000);

    approve($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect(FinePayment::query()->count())->toBe(0)->and($shareOut->refresh()->status)->toBe(ShareOut::DRAFT);
});
