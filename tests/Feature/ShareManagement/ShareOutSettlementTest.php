<?php

use App\Actions\LoanManagement\RecordExistingLoan;
use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\PaymentTransaction;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\User;
use App\Support\XlsxReader;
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

    foreach ([$this->member, $this->other] as $member) {
        app(RecordSharePurchase::class)->handle($this->group, $member, $this->chair, 10, Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 50000, null);
    }

    [, $this->loan] = app(RecordExistingLoan::class)->handle(
        $this->group, createLoanProductFor($this->group, ['interest_rate' => 0]), $this->chair,
        ['group_member_id' => $this->member->id, 'requested_amount' => 300000, 'duration_months' => 3, 'purpose' => 'Test'],
        Carbon::parse('2025-11-01'), Carbon::parse('2025-11-01'),
    );
    $this->fine = $this->group->memberFines()->forceCreate([
        'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $this->member->id,
        'fine_type_id' => $this->group->fineTypes()->create(['name' => 'Late', 'code' => 'LATE', 'default_amount' => 5000, 'status' => 'active'])->id,
        'fine_number' => 'FIN-1', 'reason' => 'Late', 'fine_date' => '2025-05-01', 'amount' => 5000, 'balance' => 5000, 'status' => 'pending', 'issued_by' => $this->chair->id,
    ]);
});

function postedShareOut(array $settings = []): ShareOut
{
    test()->actingAs(test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => test()->cycle->id, 'settings' => shareOutSettings($settings),
    ])->assertCreated();
    $shareOut = ShareOut::query()->latest('id')->firstOrFail();
    test()->patchJson(route('groups.share-outs.approve', [test()->group, $shareOut]))->assertOk();
    test()->patchJson(route('groups.share-outs.post', [test()->group, $shareOut]))->assertOk();

    return $shareOut->refresh();
}

function memberRow(ShareOut $shareOut, $member): MemberShareOut
{
    return $shareOut->memberShareOuts()->where('group_member_id', $member->id)->sole();
}

function payMemberOf(ShareOut $shareOut, $member, int $amount): ShareOutPayment
{
    test()->actingAs(test()->chair)->postJson(route('groups.share-outs.payments.store', [test()->group, $shareOut]), [
        'member_share_out_id' => memberRow($shareOut, $member)->id, 'amount' => $amount,
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'payment_date' => '2026-01-15',
    ])->assertCreated();

    return ShareOutPayment::query()->latest('id')->firstOrFail();
}

function reversePayment(ShareOut $shareOut, ShareOutPayment $payment, ?User $as = null, string $reason = 'Wrong member')
{
    return test()->actingAs($as ?? test()->chair)->patchJson(route('groups.share-outs.payments.reverse', [test()->group, $shareOut, $payment]), ['reason' => $reason]);
}

function reverseShareOut(ShareOut $shareOut, ?User $as = null, string $reason = 'Wrong pool')
{
    return test()->actingAs($as ?? test()->chair)->patchJson(route('groups.share-outs.reverse', [test()->group, $shareOut]), ['reason' => $reason]);
}

function groupCashNow(): float
{
    return app(BuildCashReconciliation::class)->handle(test()->group, null, null, null)['balance'];
}

function sharesHeld($member): int
{
    return (int) $member->memberShareTransactions()->holdings()->sum(MemberShareTransaction::signed('number_of_shares'));
}

test('reversing a payment keeps it on record and the money is owed again', function () {
    $shareOut = postedShareOut();
    $cash = groupCashNow();
    $payment = payMemberOf($shareOut, $this->other, 500000);

    reversePayment($shareOut, $payment)->assertOk();

    expect($payment->refresh())->status->toBe('reversed')->reversed_by->toBe($this->chair->id)->reversal_reason->toBe('Wrong member')
        ->and(memberRow($shareOut, $this->other))->amount_paid->toBe('0.00')->status->toBe('pending')
        ->and($shareOut->refresh()->payout_status)->toBe('unpaid')
        ->and(PaymentTransaction::query()->where('transaction_type', 'share_out_payment')->sole()->status)->toBe('reversed')
        ->and(groupCashNow())->toBe($cash);

    reversePayment($shareOut, $payment)->assertUnprocessable();

    expect(memberRow($shareOut, $this->other)->amount_paid)->toBe('0.00');
});

test('a reversal needs an approver role and a reason', function () {
    $shareOut = postedShareOut(['approver_roles' => ['Chairperson']]);
    $payment = payMemberOf($shareOut, $this->other, 1000);

    reversePayment($shareOut, $payment, $this->treasurer)->assertForbidden();
    reversePayment($shareOut, $payment, reason: '')->assertJsonValidationErrors('reason');
    reverseShareOut($shareOut, $this->treasurer)->assertForbidden();
    reverseShareOut($shareOut, $this->plain)->assertForbidden();
    reverseShareOut($shareOut, reason: '')->assertJsonValidationErrors('reason');

    expect($payment->refresh()->status)->toBe('paid')->and($shareOut->refresh()->status)->toBe('posted');
});

test('a payment cannot be reversed through another share out', function () {
    $shareOut = postedShareOut();
    $payment = payMemberOf($shareOut, $this->other, 1000);
    $elsewhere = ShareOut::factory()->posted()->create([
        'group_id' => $this->group->id,
        'financial_cycle_id' => FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2])->id,
    ]);

    reversePayment($elsewhere, $payment)->assertNotFound();
});

test('reversing a share out restores shares, loans and fines and keeps the reversed entries', function () {
    $shareOut = postedShareOut();
    $payment = payMemberOf($shareOut, $this->other, 500000);

    reverseShareOut($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');

    reversePayment($shareOut, $payment)->assertOk();
    $cash = groupCashNow();
    reverseShareOut($shareOut)->assertOk();

    expect($shareOut->refresh())->status->toBe('reversed')->reversal_reason->toBe('Wrong pool')
        ->and(sharesHeld($this->member))->toBe(10)
        ->and($this->loan->refresh())->outstanding_balance->toBe('300000.00')->status->toBe('active')
        ->and($this->fine->refresh())->balance->toBe('5000.00')->amount_paid->toBe('0.00')->status->toBe('pending')
        ->and(MemberShareTransaction::query()->where('status', 'reversed')->count())->toBe(2)
        ->and($this->loan->loanRepayments()->sole()->status)->toBe('reversed')
        ->and($this->fine->finePayments()->sole()->status)->toBe('reversed')
        ->and(groupCashNow())->toBe($cash)
        ->and($shareOut->events()->pluck('action')->last())->toBe('reversed');

    $this->getJson(route('groups.shares.index', $this->group))->assertJsonPath('totals.shares', 20)->assertJsonPath('totals.amount', 1000000);

    reverseShareOut($shareOut)->assertUnprocessable();
});

test('a reversed cycle can be shared out again', function () {
    $first = postedShareOut();
    reverseShareOut($first)->assertOk();

    $second = postedShareOut();

    expect($second->id)->not->toBe($first->id)
        ->and($second->share_out_number)->toBe("{$first->share_out_number}-2")
        ->and(sharesHeld($this->member))->toBe(0)
        ->and($this->loan->refresh()->outstanding_balance)->toBe('0.00')
        ->and(ShareOut::query()->count())->toBe(2);
});

test('a share out under a later one, or one without recorded entries, cannot be reversed', function () {
    $shareOut = postedShareOut();
    $later = ShareOut::factory()->posted()->create([
        'group_id' => $this->group->id,
        'financial_cycle_id' => FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'])->id,
    ]);

    reverseShareOut($shareOut)->assertUnprocessable()->assertJsonValidationErrors('status');
    reverseShareOut($later)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($shareOut->refresh()->status)->toBe('posted')->and($later->refresh()->status)->toBe('posted');
});

test('the page reconciles the figures and shows the cash against what is unpaid', function () {
    $shareOut = postedShareOut();

    $response = $this->getJson(route('groups.share-outs.show', [$this->group, $shareOut]))->assertOk();

    expect(collect($response->json('reconciliation.checks'))->pluck('ok')->all())->toBe([true, true, true, true, true])
        // 500,000 for the other member, and 500,000 less the loan and fine for the borrower.
        ->and($response->json('reconciliation.unpaid'))->toEqual(695000)
        ->and($response->json('reconciliation.cash_available'))->toEqual(700000);

    $this->actingAs($this->plain)->getJson(route('groups.share-outs.show', [$this->group, $shareOut]))->assertJsonMissingPath('reconciliation');
});

test('the summary and statements carry the dates, rules, totals, members and unpaid amounts', function () {
    $shareOut = postedShareOut();
    payMemberOf($shareOut, $this->other, 200000);
    $download = function (User $user, array $query = []) use ($shareOut): array {
        $file = $this->actingAs($user)->get(route('groups.share-outs.export', [$this->group, $shareOut, 'format' => 'xlsx', ...$query]))->assertOk();

        return array_values(XlsxReader::rows($file->baseResponse->getFile()->getPathname()));
    };
    $text = fn (array $rows) => collect($rows)->flatten()->implode('|');

    expect($text($download($this->treasurer)))
        ->toContain('2025-01-01 to 2025-12-31', 'Financial cutoff|2025-12-31', 'Profit method|paid shares', 'Unpaid|495000', $this->member->name, $this->other->name);

    expect($text($download($this->treasurer, ['member_share_out_id' => memberRow($shareOut, $this->other)->id])))
        ->toContain("Statement of {$this->other->name}", 'Payments', 'Paid|200000', 'Unpaid|300000')
        ->not->toContain($this->member->name);

    // A member gets their own statement, whichever row they ask for.
    expect($text($download($this->plain, ['member_share_out_id' => memberRow($shareOut, $this->other)->id])))
        ->toContain("Statement of {$this->member->name}")
        ->not->toContain($this->other->name);

    $this->actingAs(User::factory()->create())->get(route('groups.share-outs.export', [$this->group, $shareOut, 'format' => 'csv']))->assertForbidden();
});

test('payout tracking shows managers everyone and members themselves', function () {
    $shareOut = postedShareOut(['capital_policy' => 'percentage', 'capital_percentage' => 50, 'loan_policy' => 'carry_forward']);
    payMemberOf($shareOut, $this->other, 250000);
    $url = route('groups.share-outs.payouts', [$this->group, 'unpaid' => 1]);

    // Fines are still deducted from the borrower: 250,000 - 5,000.
    $this->actingAs($this->treasurer)->getJson($url)->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('totals.unpaid', 245000)
        ->assertJsonPath('totals.paid', 250000)
        ->assertJsonPath('totals.carried', 500000);

    $this->actingAs($this->plain)->getJson($url)->assertJsonCount(1, 'data')->assertJsonPath('totals.net', 245000);
    $this->actingAs($this->chair)->get(route('groups.share-outs.payouts', $this->group))->assertOk()->assertSee('share-out-payout-tracking', false);
    $this->actingAs(User::factory()->create())->getJson($url)->assertForbidden();
});

test('a payout held back for a loan is released once the loan is repaid', function () {
    $shareOut = postedShareOut(['loan_policy' => 'require_repayment']);
    $url = route('groups.share-outs.payouts', $this->group);
    $blockedReason = fn () => collect($this->actingAs($this->chair)->getJson($url)->json('data'))->firstWhere('member.id', $this->member->id)['blocked_reason'];

    expect($blockedReason())->toContain('300,000.00');

    $this->loan->update(['outstanding_balance' => 0]);

    expect($blockedReason())->toBeNull();
});

test('leaders edit the template without a cycle', function () {
    $settings = [...shareOutSettings(['profit_method' => 'equal']), 'manual_surplus' => 5];
    $url = route('groups.share-outs.template.update', $this->group);

    $this->actingAs($this->treasurer)->putJson($url, ['settings' => $settings])->assertForbidden();
    $this->actingAs($this->chair)->putJson($url, ['settings' => []])->assertUnprocessable();
    $this->putJson($url, ['settings' => $settings])->assertOk();

    expect($this->group->shareOutConfiguration->settings)
        ->toHaveKey('profit_method', 'equal')
        ->not->toHaveKeys(['cutoff_date', 'manual_surplus']);

    $this->get(route('groups.share-outs.template.show', $this->group))->assertOk()->assertSee('share-out-template', false);
});
