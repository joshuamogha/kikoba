<?php

namespace App\Actions\ShareManagement;

use App\Actions\LoanManagement\RebuildLoanPayments;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinePayment;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\ShareManagement\ShareOutPayment;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReverseShareOut
{
    public function __construct(private RebuildLoanPayments $rebuild) {}

    /**
     * Undo a posted share out. Its share returns, loan repayments and fine payments are kept and marked reversed, so they stop
     * counting: shares are held again, and loans and fines are owed again. The share out stays on record as reversed.
     *
     * @throws ValidationException
     */
    public function handle(ShareOut $shareOut, User $user, string $reason): void
    {
        DB::transaction(function () use ($shareOut, $user, $reason): void {
            Group::query()->lockForUpdate()->findOrFail($shareOut->group_id);

            $shareOut = ShareOut::query()->lockForUpdate()->findOrFail($shareOut->id);

            if ($shareOut->status !== ShareOut::POSTED) {
                $this->fail('Only a posted share out can be reversed.');
            }

            if ($shareOut->settings === null) {
                $this->fail('This older share out did not record what it settled, so it cannot be reversed here.');
            }

            if (ShareOutPayment::query()->where('status', ShareOutPayment::PAID)->whereIn('member_share_out_id', $shareOut->memberShareOuts()->select('id'))->exists()) {
                $this->fail('Reverse the payments of this share out first.');
            }

            // A later share out was worked out on top of this one.
            if (ShareOut::query()
                ->where('group_id', $shareOut->group_id)
                ->whereIn('status', [ShareOut::APPROVED, ShareOut::POSTED])
                ->whereHas('financialCycle', fn ($cycle) => $cycle->whereDate('start_date', '>', $shareOut->financialCycle->start_date))
                ->exists()) {
                $this->fail('A later cycle already has an approved or posted share out. Withdraw or reverse that one first.');
            }

            $rows = $shareOut->memberShareOuts()->pluck('id');

            MemberShareTransaction::query()->whereIn('member_share_out_id', $rows)->where('status', 'approved')->update(['status' => 'reversed']);

            $repayments = LoanRepayment::query()->whereIn('member_share_out_id', $rows)->where('status', 'approved');
            $loanIds = $repayments->clone()->pluck('loan_id')->unique();
            $repayments->update(['status' => 'reversed']);
            Loan::query()->lockForUpdate()->findMany($loanIds)->each(fn (Loan $loan) => $this->rebuild->handle($loan));

            FinePayment::query()->whereIn('member_share_out_id', $rows)->where('status', 'approved')->with('memberFine')->get()
                ->each(function (FinePayment $payment): void {
                    $payment->update(['status' => 'reversed']);
                    $payment->memberFine->reversePayment($payment->amount);
                });

            $shareOut->memberShareOuts()->update(['status' => 'pending', 'paid_at' => null]);
            $shareOut->update([
                'status' => ShareOut::REVERSED,
                'payout_status' => ShareOut::UNPAID,
                'completed_at' => null,
                'reversed_by' => $user->id,
                'reversed_at' => now(),
                'reversal_reason' => $reason,
            ]);
            $shareOut->record('reversed', $user, $reason);
        });
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
