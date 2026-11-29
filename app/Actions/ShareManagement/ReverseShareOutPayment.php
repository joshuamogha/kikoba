<?php

namespace App\Actions\ShareManagement;

use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\ShareOut;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReverseShareOutPayment
{
    /**
     * Cancel a payout recorded by mistake or returned. The payment and its payment transaction are kept and marked reversed, so
     * the money counts as still in the group and still owed to the member.
     *
     * @throws ValidationException
     */
    public function handle(ShareOut $shareOut, ShareOutPayment $payment, User $user, string $reason): void
    {
        DB::transaction(function () use ($shareOut, $payment, $user, $reason): void {
            Group::query()->lockForUpdate()->findOrFail($shareOut->group_id);

            $payment = ShareOutPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== ShareOutPayment::PAID) {
                throw ValidationException::withMessages(['status' => 'This payment is already reversed.']);
            }

            $row = MemberShareOut::query()->lockForUpdate()->findOrFail($payment->member_share_out_id);
            $paid = Money::cents($row->amount_paid) - Money::cents($payment->amount);

            $payment->update(['status' => ShareOutPayment::REVERSED, 'reversed_by' => $user->id, 'reversed_at' => now(), 'reversal_reason' => $reason]);
            $payment->paymentTransactions()->update(['status' => 'reversed']);
            $row->update(['amount_paid' => Money::decimal($paid), 'status' => $paid > 0 ? MemberShareOut::PARTIAL : MemberShareOut::PENDING, 'paid_at' => null]);

            $shareOut = $shareOut->fresh();
            $shareOut->refreshPayoutStatus();
            $shareOut->record('payment reversed', $user, "{$payment->payment_number}: {$reason}");
        });
    }
}
