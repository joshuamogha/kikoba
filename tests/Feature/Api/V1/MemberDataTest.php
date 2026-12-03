<?php

use App\Actions\ReportManagement\BuildMemberStatement;
use App\Models\PaymentManagement\FinancialCycle;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-04-15');
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair, ['name' => 'Umoja']);
    $this->plain = User::factory()->create();
    $this->member = addMemberTo($this->group, $this->plain);
    $this->other = User::factory()->create();
    $this->otherMember = addMemberTo($this->group, $this->other);
    $this->group->groupSetting()->update(['share_price' => 5000]);
    $this->fund = createFundFor($this->group);
    $this->cycle = FinancialCycle::factory()->create(['group_id' => $this->group->id, 'cycle_number' => 2, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'status' => 'open']);
    $this->url = fn (string $name, ?int $group = null) => route("api.v1.groups.{$name}", $group ?? $this->group->id);
});

test('a person sees the groups they belong to with their own membership in each', function () {
    createGroupFor(User::factory()->create(), ['name' => 'Not mine']);
    $second = createGroupFor(User::factory()->create(), ['name' => 'Akiba']);
    addMemberTo($second, $this->plain, ['Treasurer']);

    Sanctum::actingAs($this->plain);

    $groups = $this->getJson(route('api.v1.groups.index'))->assertOk()->json('data');

    expect(array_column($groups, 'name'))->toBe(['Akiba', 'Umoja'])
        ->and($groups[1]['member'])->toMatchArray(['id' => $this->member->id, 'member_number' => $this->member->member_number, 'status' => 'active'])
        ->and($groups[1]['member']['roles'])->toBe(['Member'])
        ->and($groups[0]['member']['roles'])->toContain('Treasurer');
});

test('a group the person is not in is answered as not found, whatever the endpoint', function () {
    $outsider = User::factory()->create();
    Sanctum::actingAs($outsider);

    foreach (['cycles', 'me.summary', 'me.contributions', 'me.shares', 'me.fines', 'me.share-outs', 'me.statement'] as $name) {
        $this->getJson(($this->url)($name))->assertNotFound()->assertJsonPath('message', 'Hatukukipata ulichokitafuta.');
    }
});

test('the group endpoints need a verified phone', function () {
    Sanctum::actingAs(User::factory()->unverifiedPhone()->create());

    $this->getJson(route('api.v1.groups.index'))->assertForbidden()->assertJsonPath('code', 'phone_not_verified');
});

test('the summary shows what the person holds, owes and is owed, and never someone else\'s', function () {
    payFor($this, $this->member, '2026-04', 20000, '2026-04-10');
    payFor($this, $this->member, '2026-03', 5000, '2026-03-10', false);
    payFor($this, $this->otherMember, '2026-04', 99000, '2026-04-10');
    buyShares($this, $this->member, '2026-04', 3);
    buyShares($this, $this->otherMember, '2026-04', 9);

    Sanctum::actingAs($this->plain);

    $this->getJson(($this->url)('me.summary'))->assertOk()
        ->assertJsonPath('data.group.name', 'Umoja')
        ->assertJsonPath('data.cycle.id', $this->cycle->id)
        ->assertJsonPath('data.shares', 3)
        // 20,000 paid for the month and 15,000 for the 3 shares, which are recorded as a contribution too; the unapproved 5,000 is not counted.
        ->assertJsonPath('data.contributed_this_cycle', '35000.00')
        ->assertJsonPath('data.loan_outstanding', '0.00')
        ->assertJsonPath('data.fines_balance', '0.00')
        ->assertJsonPath('data.payout_balance', '0.00');
});

test('contributions are the person\'s own, newest first, with amounts as strings, and can be limited to a cycle', function () {
    payFor($this, $this->member, '2026-03', 5000, '2026-03-10');
    payFor($this, $this->member, '2026-04', 20000, '2026-04-10');
    payFor($this, $this->otherMember, '2026-04', 99000, '2026-04-10');

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('me.contributions'))->assertOk()->json('data');

    expect($rows)->toHaveCount(2)
        ->and($rows[0])->toMatchArray(['total' => '20000.00', 'date' => '2026-04-10', 'period' => '2026-04', 'status' => 'approved'])
        ->and($rows[0]['funds'])->toBe([['name' => $this->fund->name, 'amount' => '20000.00']]);

    $this->getJson(($this->url)('me.contributions').'?financial_cycle_id='.($this->cycle->id + 100))->assertOk()->assertJsonCount(0, 'data');
});

test('shares list the person\'s own transactions', function () {
    buyShares($this, $this->member, '2026-04', 3);
    buyShares($this, $this->otherMember, '2026-04', 9);

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('me.shares'))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)->and($rows[0])->toMatchArray(['type' => 'purchase', 'shares' => 3, 'period' => '2026-04']);
});

test('fines are the person\'s own, and the summary adds up what is owed', function () {
    $type = $this->group->fineTypes()->create(['code' => 'LATE', 'name' => 'Late', 'default_amount' => 2000, 'status' => 'active']);
    foreach ([[$this->member, 2000], [$this->otherMember, 7000]] as [$who, $amount]) {
        $this->group->memberFines()->forceCreate([
            'financial_cycle_id' => $this->cycle->id, 'group_member_id' => $who->id, 'fine_type_id' => $type->id, 'fine_number' => 'FIN-'.uniqid(),
            'reason' => 'Late', 'fine_date' => '2026-04-01', 'amount' => $amount, 'balance' => $amount, 'status' => 'pending', 'issued_by' => $this->chair->id,
        ]);
    }

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('me.fines'))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)->and($rows[0])->toMatchArray(['type' => 'Late', 'amount' => '2000.00', 'balance' => '2000.00', 'status' => 'pending']);
    $this->getJson(($this->url)('me.summary'))->assertJsonPath('data.fines_balance', '2000.00');
});

test('share-outs show only posted ones, with what was paid, and the balance still owed', function () {
    $posted = ShareOut::factory()->posted()->create(['group_id' => $this->group->id, 'financial_cycle_id' => $this->cycle->id]);
    $draft = ShareOut::factory()->create(['group_id' => $this->group->id, 'financial_cycle_id' => $this->cycle->id]);
    $mine = MemberShareOut::factory()->create(['share_out_id' => $posted->id, 'group_member_id' => $this->member->id, 'payout_amount' => 150000, 'amount_paid' => 50000, 'status' => MemberShareOut::PARTIAL]);
    MemberShareOut::factory()->create(['share_out_id' => $draft->id, 'group_member_id' => $this->member->id]);
    MemberShareOut::factory()->create(['share_out_id' => $posted->id, 'group_member_id' => $this->otherMember->id]);

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('me.share-outs'))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0])->toMatchArray(['id' => $mine->id, 'payout' => '150000.00', 'paid' => '50000.00', 'balance' => '100000.00', 'status' => 'partial']);
    $this->getJson(($this->url)('me.summary'))->assertJsonPath('data.payout_balance', '100000.00');
});

test('the statement is the person\'s own for the chosen cycle', function () {
    payFor($this, $this->member, '2026-04', 20000, '2026-04-10');
    payFor($this, $this->otherMember, '2026-04', 99000, '2026-04-10');

    Sanctum::actingAs($this->plain);

    $this->getJson(($this->url)('me.statement'))->assertOk()
        ->assertJsonPath('data.group.name', 'Umoja')
        ->assertJsonPath('data.cycle.id', $this->cycle->id)
        ->assertJsonPath('data.member.id', $this->member->id)
        ->assertJsonStructure(['data' => ['months', 'shares', 'contributions', 'loans']]);

    $other = FinancialCycle::factory()->create(['group_id' => createGroupFor(User::factory()->create(), ['name' => 'Elsewhere'])->id]);
    $this->getJson(($this->url)('me.statement').'?financial_cycle_id='.$other->id)->assertNotFound();
});

test('the cycles of a group are listed with the current one marked', function () {
    FinancialCycle::factory()->create(['group_id' => $this->group->id, 'start_date' => '2025-01-01', 'end_date' => '2025-12-31', 'status' => 'closed']);

    Sanctum::actingAs($this->plain);

    $rows = $this->getJson(($this->url)('cycles'))->assertOk()->json('data');

    expect(collect($rows)->firstWhere('id', $this->cycle->id)['is_current'])->toBeTrue()
        ->and(collect($rows)->where('is_current', true))->toHaveCount(1);
});

test('the statement can be downloaded as a PDF made on the server', function () {
    payFor($this, $this->member, '2026-04', 20000, '2026-04-10');

    Sanctum::actingAs($this->plain);

    $response = $this->get(($this->url)('me.statement-pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect($response->getContent())->toStartWith('%PDF')
        ->and($response->headers->get('Content-Disposition'))->toContain('taarifa-')->toContain('.pdf');
});

test('the statement PDF is written in Swahili with Swahili month names and only the person\'s own figures', function () {
    payFor($this, $this->member, '2026-03', 20000, '2026-03-10');
    payFor($this, $this->otherMember, '2026-03', 99000, '2026-03-10');
    $statement = app(BuildMemberStatement::class)->handle($this->member, $this->cycle);
    app()->setLocale('sw');

    $html = view('pdf.member-statement', ['group' => $this->group, 'cycle' => $this->cycle, 'statement' => $statement])->render();

    expect($html)->toContain('Taarifa ya mwanachama')->toContain('MICHANGO')->toContain('Mac 2026')->toContain('Jumla')->toContain('20,000.00')
        ->not->toContain('99,000.00')->not->toContain('Contributions');
});

test('the statement PDF is refused for a group the person is not in', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->get(($this->url)('me.statement-pdf'))->assertNotFound();
});
