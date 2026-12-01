<?php

use App\Models\PaymentManagement\FinancialCycle;
use App\Models\PaymentManagement\GroupFund;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use App\Support\XlsxReader;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-01-15 09:00');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->member = addMemberTo($this->group, User::factory()->create());
    $this->other = addMemberTo($this->group, User::factory()->create());
    $this->group->groupMembers()->update(['joined_at' => '2024-01-01']);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id]);
    $this->savings = createFundFor($this->group, ['name' => 'Savings', 'code' => 'SAV']);
    $this->social = createFundFor($this->group, ['name' => 'Jamii', 'code' => 'SOC']);
    $this->general = createFundFor($this->group, ['name' => 'General', 'code' => 'GEN']);
    $this->shares = createFundFor($this->group, ['fund_type_id' => $this->group->fundTypes()->where('code', 'SHR')->value('id'), 'name' => 'Hisa', 'code' => 'SHR']);
});

function contributed($member, GroupFund $fund, int|float $amount, string $date = '2025-03-01', string $status = 'approved'): void
{
    $contribution = test()->group->contributions()->forceCreate([
        'group_id' => test()->group->id, 'financial_cycle_id' => test()->cycle->id, 'group_member_id' => $member->id,
        'contribution_number' => 'C-'.uniqid(), 'contribution_date' => $date, 'total_amount' => $amount,
        'payment_method_id' => test()->group->paymentMethods()->value('id'), 'status' => $status,
    ]);
    $contribution->contributionItems()->forceCreate(['contribution_id' => $contribution->id, 'group_fund_id' => $fund->id, 'amount' => $amount]);
}

function spentFrom(GroupFund $fund, int|float $amount): void
{
    test()->group->groupExpenses()->forceCreate([
        'financial_cycle_id' => test()->cycle->id, 'group_fund_id' => $fund->id, 'expense_number' => 'E-'.uniqid(),
        'group_expense_category_id' => test()->group->groupExpenseCategories()->value('id'), 'expense_date' => '2025-06-01',
        'description' => 'Funeral', 'amount' => $amount, 'payee_name' => 'Family', 'status' => 'paid', 'paid_at' => '2025-06-01',
        'requested_by' => test()->chair->id,
    ]);
}

/**
 * @param  array<int, array{0: GroupFund, 1: string}>  $funds  each fund and how much of it to pay back
 */
function paying(array $funds, array $settings = [])
{
    return test()->actingAs(test()->chair)->postJson(route('groups.share-outs.store', test()->group), [
        'financial_cycle_id' => test()->cycle->id,
        'settings' => shareOutSettings(['paid_funds' => array_map(fn (array $fund) => ['fund_id' => $fund[0]->id, 'amount' => $fund[1]], $funds), ...$settings]),
    ]);
}

function payoutOf($member): MemberShareOut
{
    return MemberShareOut::query()->where('group_member_id', $member->id)->sole();
}

test('only the ticked funds are added to the payout, savings apart from the others', function () {
    contributed($this->member, $this->savings, 50000);
    contributed($this->member, $this->social, 8000);
    contributed($this->member, $this->general, 3000);
    contributed($this->member, $this->social, 1000, status: 'pending');
    contributed($this->member, $this->social, 1000, '2025-12-31');
    contributed($this->member, $this->social, 700, '2026-01-02');

    paying([[$this->savings, 'full'], [$this->social, 'full']])->assertCreated();

    expect(payoutOf($this->member))
        ->total_savings->toBe('50000.00')
        ->other_entitlements->toBe('9000.00')
        ->net_payable->toBe('59000.00');
    expect(ShareOut::query()->sole())->total_other_entitlements->toBe('9000.00')->total_distributable->toBe('59000.00');
});

test('nothing is added when no fund is ticked', function () {
    contributed($this->member, $this->savings, 50000);

    paying([])->assertCreated();

    expect(ShareOut::query()->sole())->total_savings->toBe('0.00')->total_distributable->toBe('0.00')
        ->settings->toHaveKey('paid_funds', []);
});

test('what remains of a fund is split by what each member paid, to the cent', function () {
    contributed($this->member, $this->social, 2000);
    contributed($this->other, $this->social, 1000);
    spentFrom($this->social, 1000);

    paying([[$this->social, 'remaining']])->assertCreated();

    expect(payoutOf($this->member)->other_entitlements)->toBe('1333.33')
        ->and(payoutOf($this->other)->other_entitlements)->toBe('666.67');
});

test('a fund spent beyond what was paid in gives nothing back, and full ignores the spending', function (string $amount, string $expected) {
    contributed($this->member, $this->social, 2000);
    spentFrom($this->social, 2500);

    paying([[$this->social, $amount]])->assertCreated();

    expect(MemberShareOut::query()->where('group_member_id', $this->member->id)->value('other_entitlements') ?? '0.00')->toEqual($expected);
})->with([
    'what remains' => ['remaining', '0.00'],
    'in full' => ['full', '2000.00'],
]);

test('a member left out of the profit still gets the funds back, and deductions can use them', function () {
    contributed($this->member, $this->social, 8000);
    $fine = $this->group->memberFines()->forceCreate([
        'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $this->member->id,
        'fine_type_id' => $this->group->fineTypes()->create(['name' => 'Late', 'code' => 'LATE', 'default_amount' => 3000, 'status' => 'active'])->id,
        'fine_number' => 'FIN-1', 'reason' => 'Late', 'fine_date' => '2025-05-01', 'amount' => 3000, 'balance' => 3000, 'status' => 'pending', 'issued_by' => $this->chair->id,
    ]);

    paying([[$this->social, 'full']], ['minimum_shares' => 10])->assertCreated();
    $shareOut = ShareOut::query()->sole();

    expect(payoutOf($this->member))->fine_deduction->toBe('3000.00')->net_payable->toBe('5000.00');

    $this->patchJson(route('groups.share-outs.approve', [$this->group, $shareOut]))->assertOk();
    $this->patchJson(route('groups.share-outs.post', [$this->group, $shareOut]))->assertOk();

    expect($fine->refresh()->status)->toBe('paid');

    $reconciliation = $this->getJson(route('groups.share-outs.show', [$this->group, $shareOut]))->json('reconciliation.checks');

    expect(collect($reconciliation)->pluck('ok')->all())->toBe([true, true, true, true, true]);
});

test('the shares fund, the general fund less expenses and another group fund cannot be chosen', function (string $fund, string $amount, string $field) {
    $other = createGroupFor(User::factory()->create(), ['name' => 'Other']);
    $this->foreign = createFundFor($other, ['name' => 'Foreign', 'code' => 'SOC']);

    paying([[$this->{$fund}, $amount]])->assertJsonValidationErrors("settings.paid_funds.0.{$field}");

    expect(ShareOut::query()->count())->toBe(0);
})->with([
    'the shares fund' => ['shares', 'full', 'fund_id'],
    'what remains of the general fund' => ['general', 'remaining', 'amount'],
    'a fund of another group' => ['foreign', 'full', 'fund_id'],
]);

test('settings saved before funds could be chosen are not reused', function () {
    paying([])->assertCreated();
    $shareOut = ShareOut::query()->sole();
    $shareOut->update(['settings' => [...$shareOut->settings, 'savings_policy' => 'return']]);

    $this->putJson(route('groups.share-outs.update', [$this->group, $shareOut]))->assertJsonValidationErrors('settings');
});

test('the template keeps the chosen funds', function () {
    $this->actingAs($this->chair)->putJson(route('groups.share-outs.template.update', $this->group), [
        'settings' => shareOutSettings(['paid_funds' => [['fund_id' => $this->social->id, 'amount' => 'remaining']]]),
    ])->assertOk();

    expect($this->group->shareOutConfiguration->settings['paid_funds'])->toBe([['fund_id' => $this->social->id, 'amount' => 'remaining']]);
});

test('the download names the funds paid out and shows the amounts', function () {
    contributed($this->member, $this->social, 8000);
    paying([[$this->social, 'full']])->assertCreated();

    $file = $this->get(route('groups.share-outs.export', [$this->group, ShareOut::query()->sole(), 'format' => 'xlsx']))->assertOk();
    $text = collect(array_values(XlsxReader::rows($file->baseResponse->getFile()->getPathname())))->flatten()->implode('|');

    expect($text)->toContain('Paid funds|Jamii (in full)', 'Other funds paid back|8000', 'Other funds');
});
