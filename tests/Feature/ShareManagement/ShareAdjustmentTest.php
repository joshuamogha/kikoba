<?php

use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\PaymentTransaction;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-05 09:00');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
});

function purchaseFor($member, int $shares, string $date = '2025-03-01'): MemberShareTransaction
{
    $date = Carbon::parse($date);

    return app(RecordSharePurchase::class)->handle(test()->group, $member, test()->chair, $shares, $date, $date->copy()->startOfMonth(), null, 10000, null)[0];
}

function adjust(MemberShareTransaction $purchase, array $data = [], ?User $as = null)
{
    return test()->actingAs($as ?? test()->chair)->postJson(route('groups.shares.adjustments.store', [test()->group, $purchase]), [
        'type' => 'return', 'number_of_shares' => 5, 'transaction_date' => '2026-01-05',
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'reason' => 'Member asked', ...$data,
    ]);
}

function cashInHand(): float
{
    return app(BuildCashReconciliation::class)->handle(test()->group, null, null, null)['balance'];
}

test('a return takes shares off without changing the purchase and pays out what was paid for them', function () {
    $purchase = purchaseFor($this->member, 20);

    adjust($purchase)->assertCreated();

    $return = MemberShareTransaction::query()->where('transaction_type', 'return')->sole();

    expect($return)->source_transaction_id->toBe($purchase->id)->number_of_shares->toBe(5)->total_amount->toBe('50000.00')
        ->and($purchase->refresh())->number_of_shares->toBe(20)->status->toBe('approved')
        ->and(cashInHand())->toBe(150000.0)
        ->and(PaymentTransaction::query()->where('transaction_type', 'share_refund')->sole()->amount)->toBe('50000.00');

    $this->getJson(route('groups.shares.index', $this->group))
        ->assertJsonPath('totals.shares', 15)
        ->assertJsonPath('totals.amount', 150000)
        ->assertJsonPath('data.1.remaining_shares', 15);
    $this->getJson(route('groups.members.index', $this->group))->assertJsonFragment(['shares_count' => 15]);
    $this->getJson(route('reports.group-statement', ['group_id' => $this->group->id]))
        ->assertJsonPath('data.summary.shares', 15)
        ->assertJsonPath('data.checks.hisa_difference', 0);
});

test('a reversal cancels everything left of a purchase', function () {
    $purchase = purchaseFor($this->member, 20);
    adjust($purchase)->assertCreated();

    adjust($purchase, ['type' => 'reversal', 'number_of_shares' => null, 'payment_method_id' => null])->assertCreated();

    expect(MemberShareTransaction::query()->where('transaction_type', 'reversal')->sole()->number_of_shares)->toBe(15)
        ->and(cashInHand())->toBe(0.0)
        ->and(app(RecordSharePurchase::class)->heldIn($this->member, Carbon::parse('2025-03-01')))->toBe(0);

    adjust($purchase)->assertUnprocessable()->assertJsonValidationErrors('type');
});

test('more shares than are left, or than there is cash for, cannot be returned', function () {
    $purchase = purchaseFor($this->member, 20);

    adjust($purchase, ['number_of_shares' => 21])->assertUnprocessable()->assertJsonValidationErrors('number_of_shares');

    $this->group->groupExpenses()->forceCreate([
        'financial_cycle_id' => $this->cycle->id, 'group_fund_id' => $this->group->groupFunds()->value('id'),
        'expense_number' => 'E-1', 'group_expense_category_id' => $this->group->groupExpenseCategories()->value('id'),
        'expense_date' => '2025-06-01', 'description' => 'Rent', 'amount' => 180000, 'payee_name' => 'Duka',
        'status' => 'paid', 'paid_at' => '2025-06-01', 'requested_by' => $this->chair->id,
    ]);

    adjust($purchase, ['number_of_shares' => 3])->assertUnprocessable()->assertJsonValidationErrors('number_of_shares');

    expect(MemberShareTransaction::query()->count())->toBe(1);
});

test('the effective date must fall between the purchase and today', function (string $date) {
    adjust(purchaseFor($this->member, 20), ['transaction_date' => $date])
        ->assertUnprocessable()->assertJsonValidationErrors('transaction_date');
})->with(['before the purchase' => '2025-02-28', 'tomorrow' => '2026-01-06']);

test("today is the group's date, not the server's", function () {
    // 22:30 UTC is already the next day in Dar es Salaam.
    $this->travelTo('2026-01-05 22:30');

    adjust(purchaseFor($this->member, 20), ['transaction_date' => '2026-01-06'])->assertCreated();
});

test('only leaders and the treasurer adjust shares, and only those of their group', function () {
    $purchase = purchaseFor($this->member, 20);

    adjust($purchase, as: $this->plain)->assertForbidden();

    $other = createGroupFor(User::factory()->create(), ['name' => 'Other']);
    $this->actingAs($this->chair)
        ->postJson(route('groups.shares.adjustments.store', [$this->group, $other->memberShareTransactions()->forceCreate([
            ...$purchase->only(['group_member_id', 'financial_cycle_id', 'transaction_type', 'number_of_shares', 'price_per_share', 'total_amount', 'transaction_date', 'status']),
            'transaction_number' => 'OTHER-1',
        ])]), [])
        ->assertNotFound();

    expect(MemberShareTransaction::query()->where('transaction_type', 'return')->count())->toBe(0);
});

test('shares of an approved share out can no longer change', function () {
    $purchase = purchaseFor($this->member, 20);
    ShareOut::factory()->posted()->create(['group_id' => $this->group->id, 'financial_cycle_id' => $this->cycle->id]);

    adjust($purchase)->assertUnprocessable()->assertJsonValidationErrors('type');
});

test('a share out pays back only the shares still held, and a reversed purchase earns no profit', function () {
    $other = addMemberTo($this->group, User::factory()->create());
    $returned = purchaseFor($this->member, 10);
    $reversed = purchaseFor($other, 10);
    $chairMember = $this->group->groupMembers()->orderBy('id')->firstOrFail();
    $fine = $this->group->memberFines()->forceCreate([
        'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $chairMember->id,
        'fine_type_id' => $this->group->fineTypes()->create(['name' => 'Late', 'code' => 'LATE', 'default_amount' => 3000, 'status' => 'active'])->id,
        'fine_number' => 'FIN-1', 'reason' => 'Late', 'fine_date' => '2025-05-01', 'amount' => 3000, 'balance' => 3000, 'status' => 'pending', 'issued_by' => $this->chair->id,
    ]);
    $this->actingAs($this->chair)->postJson(route('member-fines.pay', $fine), [
        'amount' => 3000, 'payment_method_id' => $this->group->paymentMethods()->value('id'), 'payment_date' => '2025-06-01',
    ])->assertOk();
    // Returned after the cycle ended, so the profit of the cycle is still earned on all ten shares.
    adjust($returned)->assertCreated();
    $this->postJson(route('groups.share-outs.store', $this->group), ['financial_cycle_id' => $this->cycle->id, 'settings' => shareOutSettings()])->assertCreated();
    $rowFor = fn ($member) => MemberShareOut::query()->where('group_member_id', $member->id)->sole();

    expect($rowFor($this->member))->number_of_shares->toBe(5)->share_value->toBe('50000.00')->profit_amount->toBe('1500.00')
        ->and($rowFor($other))->profit_amount->toBe('1500.00');

    adjust($reversed, ['type' => 'reversal'])->assertCreated();
    $shareOut = ShareOut::query()->sole();

    // The draft still counts the reversed shares, so it cannot be approved.
    $this->patchJson(route('groups.share-outs.approve', [$this->group, $shareOut]))->assertUnprocessable()->assertJsonValidationErrors('status');

    $this->putJson(route('groups.share-outs.update', [$this->group, $shareOut]))->assertOk();

    expect($rowFor($this->member))->profit_amount->toBe('3000.00')
        ->and(MemberShareOut::query()->where('group_member_id', $other->id)->value('share_value') ?? 0)->toEqual(0);
});

test('the group timezone can be changed to a real one only', function () {
    $update = fn (string $timezone) => $this->actingAs($this->chair)->putJson(route('groups.update', $this->group), ['name' => 'Test Group', 'timezone' => $timezone]);

    expect($this->group->refresh()->timezone)->toBe('Africa/Dar_es_Salaam');

    $update('Mars/Olympus')->assertUnprocessable()->assertJsonValidationErrors('timezone');
    $update('Africa/Kigali')->assertOk();

    expect($this->group->refresh()->timezone)->toBe('Africa/Kigali');
});

test('the share totals query selects only totals, as MySQL requires', function () {
    purchaseFor($this->member, 20);
    DB::enableQueryLog();

    $this->actingAs($this->chair)->getJson(route('groups.shares.index', $this->group))->assertOk();

    // SQLite accepts row columns beside a total, so the SQL itself is checked.
    $totals = collect(DB::getQueryLog())->pluck('query')->sole(fn (string $sql) => str_contains($sql, 'as shares'));

    expect($totals)->not->toContain('.*')->not->toContain('adjusted_shares');
});
