<?php

namespace App\Actions\ShareManagement;

use App\Actions\LoanManagement\AllocateLoanRepayment;
use App\Actions\NotificationManagement\SendMemberAlerts;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\PaymentManagement\FinePayment;
use App\Models\SettingManagement\MemberFine;
use App\Models\ShareManagement\MemberShareOut;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\ShareManagement\ShareOut;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PostShareOut
{
    public function __construct(private AllocateLoanRepayment $allocate) {}

    /**
     * Record what an approved share out settles: share returns, loan repayments and fine payments. None of these moves cash,
     * which only leaves with a payout. Everything is recorded together or not at all, and only once.
     *
     * What was approved is never changed. When a loan, fine or purchase can no longer take the approved amount, nothing is
     * recorded and the differences are kept on the share out for someone to review.
     *
     * @throws ValidationException
     */
    public function handle(ShareOut $shareOut, User $poster): void
    {
        $error = DB::transaction(function () use ($shareOut, $poster): ?string {
            Group::query()->lockForUpdate()->findOrFail($shareOut->group_id);

            $shareOut = ShareOut::query()->lockForUpdate()->findOrFail($shareOut->id);

            if ($shareOut->status !== ShareOut::APPROVED) {
                return $shareOut->status === ShareOut::POSTED ? 'This share out is already posted.' : 'Only an approved share out can be posted.';
            }

            $posting = $shareOut->approved_snapshot['posting'];
            $rows = $shareOut->memberShareOuts()->with('groupMember:id,name')->orderBy('group_member_id')->get();
            $discrepancies = $rows->flatMap(fn (MemberShareOut $row) => $this->discrepancies($row, $posting[$row->group_member_id]))->values()->all();

            if ($discrepancies !== []) {
                $shareOut->update(['discrepancies' => $discrepancies]);
                $shareOut->record('flagged', $poster, mb_substr(implode(' ', $discrepancies), 0, 1000));

                return 'Nothing was posted: records changed after the approval. Review the differences, then withdraw the approval and recalculate.';
            }

            $date = $shareOut->group->todayDate();

            foreach ($rows as $row) {
                $plan = $posting[$row->group_member_id];

                $this->returnShares($shareOut, $row, $plan['returns'], $date, $poster);
                $this->repayLoans($row, $plan['loans'], $date, $poster);
                $this->payFines($row, $plan['fines'], $date, $poster);
            }

            $shareOut->update(['status' => ShareOut::POSTED, 'posted_by' => $poster->id, 'posted_at' => now(), 'discrepancies' => null]);
            $shareOut->record('posted', $poster);

            // Members who are owed nothing in cash need no payment.
            $shareOut->memberShareOuts()->where('payout_amount', 0)->update(['status' => MemberShareOut::PAID]);
            $shareOut->refreshPayoutStatus();

            return null;
        });

        // Thrown here, so that the differences found are kept.
        if ($error !== null) {
            throw ValidationException::withMessages(['status' => $error]);
        }

        app(SendMemberAlerts::class)->shareOutPosted($shareOut->refresh());
    }

    /**
     * Where the approved amounts of a member no longer fit the records.
     *
     * @param  array{returns: array<int, array{purchase_id: int, shares: int}>, loans: array<int, array{loan_id: int, amount: int, components: array<int, string>|null}>, fines: array<int, array{fine_id: int, amount: int}>}  $plan
     * @return array<int, string>
     */
    private function discrepancies(MemberShareOut $row, array $plan): array
    {
        $name = $row->groupMember->name;
        $money = fn (int $cents): string => number_format($cents / 100, 2);
        $found = [];

        foreach ($plan['returns'] as ['purchase_id' => $id, 'shares' => $shares]) {
            $purchase = MemberShareTransaction::query()->lockForUpdate()->find($id);
            $left = $purchase === null ? 0 : $purchase->number_of_shares - (int) $purchase->adjustments()->where('status', 'approved')->sum('number_of_shares');

            if ($shares > $left) {
                $found[] = "{$name}: {$shares} shares were to be returned from a purchase with {$left} left.";
            }
        }

        foreach ($plan['loans'] as $offset) {
            $loan = Loan::query()->lockForUpdate()->find($offset['loan_id']);
            $owed = $loan === null ? 0 : Money::cents($loan->outstanding_balance);

            if ($loan !== null && $offset['components'] !== null) {
                $owed = min($owed, (int) $loan->loanInstallments()->get()->sum(fn ($installment) => array_sum(array_map(
                    fn (string $part) => Money::cents($installment->{"{$part}_due"}) - Money::cents($installment->{"{$part}_paid"}),
                    $offset['components'],
                ))));
            }

            if ($offset['amount'] > $owed) {
                $found[] = "{$name}: {$money($offset['amount'])} was approved against a loan that can now take {$money($owed)}.";
            }
        }

        foreach ($plan['fines'] as $offset) {
            $fine = MemberFine::query()->lockForUpdate()->find($offset['fine_id']);
            $owed = $fine === null || $fine->status === 'waived' ? 0 : Money::cents($fine->balance);

            if ($offset['amount'] > $owed) {
                $found[] = "{$name}: {$money($offset['amount'])} was approved against a fine that now owes {$money($owed)}.";
            }
        }

        return $found;
    }

    /**
     * @param  array<int, array{purchase_id: int, shares: int}>  $returns
     */
    private function returnShares(ShareOut $shareOut, MemberShareOut $row, array $returns, string $date, User $poster): void
    {
        foreach ($returns as ['purchase_id' => $purchaseId, 'shares' => $shares]) {
            $purchase = MemberShareTransaction::query()->findOrFail($purchaseId);

            $return = $shareOut->group->memberShareTransactions()->create([
                'financial_cycle_id' => $purchase->financial_cycle_id,
                'group_member_id' => $purchase->group_member_id,
                'source_transaction_id' => $purchase->id,
                'member_share_out_id' => $row->id,
                'transaction_number' => 'PENDING-'.uniqid(),
                'transaction_type' => MemberShareTransaction::RETURN,
                'number_of_shares' => $shares,
                'price_per_share' => $purchase->price_per_share,
                'total_amount' => Money::decimal($shares * Money::cents($purchase->price_per_share)),
                'transaction_date' => $date,
                'period_start' => $purchase->period_start,
                'status' => 'approved',
                'reason' => "Share out {$shareOut->share_out_number}",
                'approved_by' => $poster->id,
            ]);
            $return->update(['transaction_number' => sprintf('SHR-%s-%06d', substr($date, 0, 4), $return->id)]);
        }
    }

    /**
     * @param  array<int, array{loan_id: int, amount: int, components: array<int, string>|null}>  $offsets
     */
    private function repayLoans(MemberShareOut $row, array $offsets, string $date, User $poster): void
    {
        foreach ($offsets as $offset) {
            $loan = Loan::query()->findOrFail($offset['loan_id']);

            $repayment = LoanRepayment::query()->create([
                'loan_id' => $loan->id,
                'group_member_id' => $loan->group_member_id,
                'member_share_out_id' => $row->id,
                'repayment_number' => 'PENDING-'.uniqid(),
                'payment_date' => $date,
                'amount' => Money::decimal($offset['amount']),
                'components' => $offset['components'],
                'status' => 'approved',
                'approved_by' => $poster->id,
                'approved_at' => now(),
            ]);
            $repayment->update(['repayment_number' => sprintf('LR-%s-%06d', substr($date, 0, 4), $repayment->id)]);

            $this->allocate->handle($repayment->setRelation('loan', $loan));
        }
    }

    /**
     * @param  array<int, array{fine_id: int, amount: int}>  $offsets
     */
    private function payFines(MemberShareOut $row, array $offsets, string $date, User $poster): void
    {
        foreach ($offsets as $offset) {
            $payment = FinePayment::query()->create([
                'member_fine_id' => $offset['fine_id'],
                'member_share_out_id' => $row->id,
                'payment_number' => 'PENDING-'.uniqid(),
                'payment_date' => $date,
                'amount' => Money::decimal($offset['amount']),
                'status' => 'approved',
                'received_by' => $poster->id,
            ]);
            $payment->update(['payment_number' => sprintf('FP-%s-%06d', substr($date, 0, 4), $payment->id)]);

            MemberFine::query()->findOrFail($offset['fine_id'])->applyPayment($payment->amount);
        }
    }
}
