<?php

use App\Models\PaymentManagement\Contribution;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->chair = User::factory()->create();
    $this->group = createGroupFor($this->chair);
    $this->member = addMemberTo($this->group, User::factory()->create());
    $this->member->update(['joined_at' => '2025-01-01']);
    $this->fund = createFundFor($this->group);
    $this->group->groupSetting()->update(['share_price' => 5000, 'maximum_shares' => null]);

    [$this->from, $this->to] = collect([['Cycle 2026', '2026-01-01', '2026-12-31', 'open'], ['Cycle 2027', '2027-01-01', '2027-12-31', 'draft']])
        ->map(fn (array $cycle, int $index) => $this->group->financialCycles()->create([
            'contribution_frequency_id' => $this->group->contributionFrequencies()->value('id'),
            'name' => $cycle[0], 'cycle_number' => $index + 1, 'start_date' => $cycle[1], 'end_date' => $cycle[2], 'status' => $cycle[3],
        ]))->all();
});

test('it moves contributions paid from a date, with their shares, leaving earlier ones and cash records unchanged', function () {
    $early = payFor($this, $this->member, '2026-02', 20000, '2026-02-10');
    $late = payFor($this, $this->member, '2026-03', 10000, '2026-03-14');
    buyShares($this, $this->member, '2026-03', 2, '2026-03-14');
    $this->from->update(['status' => 'closed']);
    $purchase = MemberShareTransaction::query()->sole();

    $this->artisan('contributions:move', ['from' => $this->from->id, 'to' => $this->to->id, '--paid-from' => '2026-03-14'])
        ->expectsConfirmation('Move these 2 contribution(s) from Cycle 2026 to Cycle 2027?', 'yes')
        ->expectsOutputToContain('Moved 2 contribution(s) and 1 share record(s) to Cycle 2027.')
        ->assertSuccessful();

    expect(Contribution::query()->find($early)->financial_cycle_id)->toBe($this->from->id)
        ->and(Contribution::query()->find($late)->financial_cycle_id)->toBe($this->to->id)
        ->and($purchase->fresh()->financial_cycle_id)->toBe($this->to->id)
        ->and($purchase->contribution->financial_cycle_id)->toBe($this->to->id)
        ->and((float) Contribution::query()->find($late)->total_amount)->toBe(10000.0);
});

test('nothing moves without confirmation', function () {
    $id = payFor($this, $this->member, '2026-02', 20000);

    $this->artisan('contributions:move', ['from' => $this->from->id, 'to' => $this->to->id])
        ->expectsConfirmation('Move these 1 contribution(s) from Cycle 2026 to Cycle 2027?', 'no')
        ->assertSuccessful();

    expect(Contribution::query()->find($id)->financial_cycle_id)->toBe($this->from->id);
});

test('it refuses a closed target, an approved share out and a cycle of another group', function (Closure $arrange, string $message) {
    $id = payFor($this, $this->member, '2026-02', 20000);
    $target = $arrange($this);

    $this->artisan('contributions:move', ['from' => $this->from->id, 'to' => $target->id])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(Contribution::query()->find($id)->financial_cycle_id)->toBe($this->from->id);
})->with([
    'closed target' => [function ($test) {
        $test->to->update(['status' => 'closed']);

        return $test->to;
    }, 'is closed'],
    'approved share out' => [function ($test) {
        ShareOut::factory()->create(['group_id' => $test->group->id, 'financial_cycle_id' => $test->from->id, 'status' => ShareOut::APPROVED]);

        return $test->to;
    }, 'approved or posted share out'],
    'another group' => [fn ($test) => createGroupFor(User::factory()->create(), ['name' => 'Other'])->financialCycles()->create([
        'contribution_frequency_id' => $test->group->contributionFrequencies()->value('id'),
        'name' => 'Theirs', 'cycle_number' => 1, 'start_date' => '2027-01-01', 'end_date' => '2027-12-31', 'status' => 'open',
    ]), 'same group'],
]);

test('the page previews the contributions and moves only the chosen ones', function () {
    $first = payFor($this, $this->member, '2026-02', 20000, '2026-02-10');
    $second = payFor($this, $this->member, '2026-03', 10000, '2026-03-14');
    $query = ['group_id' => $this->group->id, 'target_cycle_id' => $this->to->id];

    $this->actingAs($this->chair)->getJson(route('financial-cycles.movable', [$this->from, ...$query, 'paid_from' => '2026-03-01']))
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second)->assertJsonPath('data.0.period', '2026-03');

    $this->actingAs($this->chair)->postJson(route('financial-cycles.move', $this->from), [...$query, 'contribution_ids' => [$second]])
        ->assertOk()->assertJsonPath('message', 'Moved 1 contribution(s) and 0 share record(s).');

    expect(Contribution::query()->find($first)->financial_cycle_id)->toBe($this->from->id)
        ->and(Contribution::query()->find($second)->financial_cycle_id)->toBe($this->to->id);
});

test('moving through the page is refused for plain members, other groups and closed targets', function () {
    $id = payFor($this, $this->member, '2026-02', 20000);
    $payload = ['group_id' => $this->group->id, 'target_cycle_id' => $this->to->id, 'contribution_ids' => [$id]];
    $url = route('financial-cycles.move', $this->from);

    $this->actingAs($this->member->user)->postJson($url, $payload)->assertForbidden();

    $other = createGroupFor($this->chair, ['name' => 'Other']);
    $this->actingAs($this->chair)->postJson($url, [...$payload, 'group_id' => $other->id])->assertNotFound();

    $this->to->update(['status' => 'closed']);
    $this->actingAs($this->chair)->postJson($url, $payload)->assertUnprocessable()->assertJsonPath('error', fn (string $error) => str_contains($error, 'is closed'));

    expect(Contribution::query()->find($id)->financial_cycle_id)->toBe($this->from->id);
});
