<?php

use App\Actions\ShareManagement\RecordSharePurchase;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use App\Support\Money;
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
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
});

function rounded(string $mode, int $surplus, array $shares = [10, 3], array $settings = []): ShareOut
{
    foreach ([test()->a, test()->b] as $index => $member) {
        app(RecordSharePurchase::class)->handle(test()->group, $member, test()->chair, $shares[$index], Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 50000, null);
    }

    test()->actingAs(test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => test()->cycle->id,
        'settings' => shareOutSettings(['payout_rounding' => $mode, 'manual_surplus' => $surplus, 'manual_surplus_reason' => 'Books', 'rounding' => 'retain', ...$settings]),
    ])->assertCreated();

    return ShareOut::query()->sole();
}

function rowFor($member): MemberShareOut
{
    return MemberShareOut::query()->where('group_member_id', $member->id)->sole();
}

test('whole number rounding is applied to what each member is paid', function () {
    expect(Money::roundToWhole(2530489575, 'nearest'))->toBe(2530489600)
        ->and(Money::roundToWhole(2530489549, 'nearest'))->toBe(2530489500)
        ->and(Money::roundToWhole(2530489575, 'down'))->toBe(2530489500)
        ->and(Money::roundToWhole(2530489575, 'none'))->toBe(2530489575);
});

test('the rounded payable sits beside the exact net payable, with the difference recorded', function (string $mode, string $a, string $b, string $difference) {
    // 1,000,001 shared 10 to 3 is 769,231.53 and 230,769.46 (a cent is left over), on top of 500,000 and 150,000 of capital.
    $shareOut = rounded($mode, 1000001);

    expect(rowFor($this->a))->net_payable->toBe('1269231.53')->payout_amount->toBe($a)
        ->and(rowFor($this->b))->net_payable->toBe('380769.46')->payout_amount->toBe($b)
        ->and($shareOut)->rounding_difference->toBe($difference)->total_payout->toBe(Money::decimal(Money::cents($a) + Money::cents($b)));
})->with([
    'nearest' => ['nearest', '1269232.00', '380769.00', '0.01'],
    'down' => ['down', '1269231.00', '380769.00', '-0.99'],
    'none' => ['none', '1269231.53', '380769.46', '0.00'],
]);

test('members are paid, and unpaid is counted, on the rounded amount', function () {
    $shareOut = rounded('nearest', 1000001);
    $this->patchJson(route('groups.share-outs.approve', [$this->group, $shareOut]))->assertOk();
    $this->patchJson(route('groups.share-outs.post', [$this->group, $shareOut]))->assertOk();
    $pay = fn (int|float $amount) => $this->postJson(route('groups.share-outs.payments.store', [$this->group, $shareOut]), [
        'member_share_out_id' => rowFor($this->b)->id, 'amount' => $amount,
        'payment_method_id' => $this->group->paymentMethods()->value('id'), 'payment_date' => '2026-01-15',
    ]);

    $pay(380769.46)->assertUnprocessable()->assertJsonValidationErrors('amount');
    $pay(380769)->assertCreated();

    expect(rowFor($this->b))->amount_paid->toBe('380769.00')->status->toBe('paid');

    $show = $this->getJson(route('groups.share-outs.show', [$this->group, $shareOut]));

    expect(collect($show->json('reconciliation.checks'))->pluck('ok')->all())->toBe([true, true, true, true, true])
        ->and($show->json('reconciliation.unpaid'))->toEqual(1269232);
});

test('a share out calculated without the choice is refused, and an older one pays the exact amount', function () {
    $this->actingAs($this->chair)->postJson(route('groups.share-outs.store', $this->group), [
        'financial_cycle_id' => $this->cycle->id,
        'settings' => collect(shareOutSettings())->except('payout_rounding')->all(),
    ])->assertJsonValidationErrors('settings.payout_rounding');

    $row = MemberShareOut::factory()->create(['share_out_id' => ShareOut::factory()->create(['group_id' => $this->group->id, 'financial_cycle_id' => FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2])->id])->id, 'group_member_id' => $this->a->id]);

    expect($row->payout_amount)->toBe('100000.00');
});

test('the distribution report lists average, counted and all shares with profit, net and rounded payable', function () {
    foreach (range(1, 12) as $month) {
        $date = sprintf('2025-%02d-05', $month);
        app(RecordSharePurchase::class)->handle($this->group, $this->a, $this->chair, $month <= 9 ? 20 : 40, Carbon::parse($date), Carbon::parse($date), null, 50000, null);
    }

    $shareOut = rounded('nearest', 1000, [0, 1], ['profit_method' => 'average_monthly_shares', 'averaging_months' => 9, 'grace_days' => 0, 'later_months' => 'capped']);
    $page = $this->get(route('groups.share-outs.distribution-report', [$this->group, $shareOut]))->assertOk();

    // 180 in the first nine months, a 20 average, then 3 later months of 40 capped at 20: 240 counted of 300 held. The other
    // member holds 1 share, so 241 are counted and a share earns 4.15 of the 1,000.
    $page->assertSeeInOrder(['Monthly average shares', 'Shares counted for profit', 'Total shares (all)', 'Share capital', 'Profit to be received', 'Other income', 'Net payable', 'Rounded payable'])
        ->assertSee($this->a->name)
        ->assertSee('Total counted shares:', false)->assertSee('241.00')->assertSee('4.15')
        ->assertSeeInOrder(['20.00', '240.00', '300', '15,000,000.00', '995.85', '0.00', '15,000,995.85', '15,000,996.00', 'Total'], false)
        ->assertSee('Print / Save as PDF')
        ->assertSee('Download image');
});

test('a member sees only their own row of the report', function () {
    $shareOut = rounded('none', 1000);

    $this->actingAs($this->a->user)->get(route('groups.share-outs.distribution-report', [$this->group, $shareOut]))
        ->assertOk()->assertSee($this->a->name)->assertDontSee($this->b->name);
    $this->actingAs(User::factory()->create())->get(route('groups.share-outs.distribution-report', [$this->group, $shareOut]))->assertForbidden();
});

test('the report shows share capital and other income, and a carried-forward column only when there is capital carried forward', function () {
    app(RecordSharePurchase::class)->handle($this->group, $this->a, $this->chair, 10, Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 50000, null);
    $returned = rounded('none', 1000, [0, 0]);

    $page = $this->get(route('groups.share-outs.distribution-report', [$this->group, $returned]))->assertOk();
    $page->assertSee('Share capital')->assertSee('500,000.00')->assertDontSee('Capital carried forward');

    $this->deleteJson(route('groups.share-outs.destroy', [$this->group, $returned]))->assertOk();

    $carried = rounded('none', 1000, [0, 0], ['capital_policy' => 'carry_forward']);

    $this->get(route('groups.share-outs.distribution-report', [$this->group, $carried]))
        ->assertOk()->assertSeeInOrder(['Share capital', 'Capital carried forward', 'Profit to be received'])->assertSee('500,000.00');
});

test('the report header is in three columns and explains the capital and income columns', function () {
    $shareOut = rounded('none', 1000);

    $page = $this->get(route('groups.share-outs.distribution-report', [$this->group, $shareOut]))->assertOk();

    $page->assertSee('grid-template-columns: repeat(3, 1fr)', false)
        ->assertSeeInOrder(['Group:', 'Share out:', 'Currency:', 'Cycle:', 'Financial cutoff:', 'Payout rounding:', 'Profit pool:', 'Total counted shares:', 'Profit per counted share:'])
        ->assertSee('Share capital is the value of all the member');
});

test('other income adds the income shared equally and other funds paid back', function () {
    app(RecordSharePurchase::class)->handle($this->group, $this->a, $this->chair, 1, Carbon::parse('2025-03-01'), Carbon::parse('2025-03-01'), null, 50000, null);
    $shareOut = rounded('none', 0);
    MemberShareOut::query()->where('group_member_id', $this->a->id)->update(['shared_income' => 59000, 'other_entitlements' => 1000]);

    $this->get(route('groups.share-outs.distribution-report', [$this->group, $shareOut->refresh()]))->assertOk()->assertSee('60,000.00');
});
