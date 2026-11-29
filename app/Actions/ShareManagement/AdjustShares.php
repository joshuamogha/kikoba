<?php

namespace App\Actions\ShareManagement;

use App\Actions\PaymentManagement\RecordPaymentTransaction;
use App\Actions\ReportManagement\BuildCashReconciliation;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdjustShares
{
    public function __construct(private BuildCashReconciliation $cash, private RecordPaymentTransaction $recordPayment) {}

    /**
     * Take shares off a purchase. A return gives a member back some or all of the shares at the price they paid. A reversal
     * cancels everything left of a purchase that was recorded by mistake. The purchase itself is never changed: a new record
     * points at it, and the money counts as going out of the group's cash.
     *
     * @param  array{type: string, number_of_shares?: int|string|null, transaction_date: string, payment_method_id?: int|string|null, reason: string}  $data
     *
     * @throws ValidationException
     */
    public function handle(Group $group, MemberShareTransaction $purchase, array $data, User $user): MemberShareTransaction
    {
        return DB::transaction(function () use ($group, $purchase, $data, $user): MemberShareTransaction {
            // Share outs, payouts and share adjustments of a group happen one at a time.
            Group::query()->lockForUpdate()->findOrFail($group->id);

            $purchase = MemberShareTransaction::query()->with('contribution')->lockForUpdate()->findOrFail($purchase->id);
            $isReturn = $data['type'] === MemberShareTransaction::RETURN;

            if ($purchase->transaction_type !== MemberShareTransaction::PURCHASE || $purchase->status !== 'approved') {
                $this->fail('type', 'Shares can only be taken off an approved purchase.');
            }

            $shareOut = ShareOut::query()->where('financial_cycle_id', $purchase->financial_cycle_id)->whereIn('status', [ShareOut::APPROVED, ShareOut::POSTED])->first();

            // An older share out paid capital back without recording it. A reversal would change shares a profit was paid on.
            if ($shareOut !== null && ($shareOut->settings === null || ! $isReturn)) {
                $this->fail('type', 'The share out of this cycle is already approved, so '.($isReturn ? 'its shares can no longer change.' : 'its purchases can no longer be reversed.'));
            }

            $remaining = $purchase->number_of_shares - (int) $purchase->adjustments()->sum('number_of_shares');
            $shares = $isReturn ? (int) $data['number_of_shares'] : $remaining;

            if ($remaining <= 0) {
                $this->fail('type', 'Nothing is left of this purchase.');
            }

            if ($shares > $remaining) {
                $this->fail('number_of_shares', "Only {$remaining} shares are left of this purchase.");
            }

            $amount = $shares * Money::cents($purchase->price_per_share);

            if ($isReturn) {
                $available = Money::cents($this->cash->handle($group, null, null, null)['balance']);

                if ($amount > $available) {
                    $this->fail('number_of_shares', 'The group does not have enough cash: the cash reconciliation shows '.number_format($available / 100, 2).' available.');
                }
            }

            $adjustment = $group->memberShareTransactions()->create([
                'financial_cycle_id' => $purchase->financial_cycle_id,
                'group_member_id' => $purchase->group_member_id,
                'source_transaction_id' => $purchase->id,
                'transaction_number' => 'PENDING-'.uniqid(),
                'transaction_type' => $data['type'],
                'number_of_shares' => $shares,
                'price_per_share' => $purchase->price_per_share,
                'total_amount' => Money::decimal($amount),
                'payment_method_id' => $isReturn ? $data['payment_method_id'] : $purchase->contribution?->payment_method_id,
                'transaction_date' => $data['transaction_date'],
                'period_start' => $purchase->period_start,
                'status' => 'approved',
                'reason' => $data['reason'],
                'approved_by' => $user->id,
            ]);
            $adjustment->update(['transaction_number' => sprintf('SHR-%d-%06d', $adjustment->transaction_date->year, $adjustment->id)]);

            if ($adjustment->payment_method_id !== null) {
                $this->recordPayment->handle($adjustment->setRelation('group', $group), $user);
            }

            return $adjustment;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
