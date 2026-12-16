<?php

use App\Models\PaymentManagement\PaymentTransaction;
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
    $this->group->groupSetting()->update(['share_price' => 5000, 'maximum_shares' => 5]);

    buyShares($this, $this->member, '2026-02', 3, '2026-02-10');
    $this->purchase = MemberShareTransaction::query()->sole();

    $this->actingAs($this->chair)->postJson(route('groups.shares.adjustments.store', [$this->group, $this->purchase]), [
        'type' => 'return', 'number_of_shares' => 3, 'transaction_date' => '2026-02-11', 'reason' => 'Mistake',
        'payment_method_id' => $this->group->paymentMethods()->value('id'),
    ])->assertCreated();

    $this->return = MemberShareTransaction::query()->where('transaction_type', 'return')->sole();
    $this->url = route('groups.shares.undo-return', [$this->group, $this->return]);
});

test('undoing a return gives the shares back and removes the money paid out', function () {
    $refund = fn () => PaymentTransaction::query()->where('transaction_type', 'share_refund')->count();
    expect($refund())->toBe(1);

    $this->actingAs($this->chair)->postJson($this->url)->assertOk();

    expect($this->return->fresh()->status)->toBe('reversed')
        ->and($refund())->toBe(0)
        ->and((int) $this->purchase->adjustments()->sum('number_of_shares'))->toBe(0);

    $this->actingAs($this->chair)->getJson(route('groups.shares.index', $this->group))->assertJsonPath('totals.shares', 3);
    $this->actingAs($this->chair)->postJson($this->url)->assertUnprocessable();
});

test('a return is not undone by a plain member, over the monthly maximum, or once shared out since', function () {
    $this->actingAs($this->member->user)->postJson($this->url)->assertForbidden();

    ShareOut::factory()->create([
        'group_id' => $this->group->id, 'financial_cycle_id' => $this->return->financial_cycle_id,
        'status' => ShareOut::APPROVED, 'approved_at' => now()->addMinute(),
    ]);
    $this->actingAs($this->chair)->postJson($this->url)->assertUnprocessable()->assertJsonValidationErrors('status');
    ShareOut::query()->delete();

    buyShares($this, $this->member, '2026-02', 4, '2026-02-12');
    $this->actingAs($this->chair)->postJson($this->url)->assertUnprocessable()->assertJsonValidationErrors('status');

    expect($this->return->fresh()->status)->toBe('approved');
});
