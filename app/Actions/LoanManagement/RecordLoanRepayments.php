<?php

namespace App\Actions\LoanManagement;

use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecordLoanRepayments
{
    /**
     * Record one or several repayments for a loan. They are pending until approved.
     *
     * @param  array<int, array{payment_date: string, amount: int|float|string, external_reference: ?string}>  $entries
     * @return array<int, LoanRepayment>
     */
    public function handle(Loan $loan, User $user, int $paymentMethodId, array $entries): array
    {
        return DB::transaction(fn (): array => array_map(function (array $entry) use ($loan, $user, $paymentMethodId): LoanRepayment {
            $date = Carbon::parse($entry['payment_date']);

            $repayment = LoanRepayment::query()->create([
                'loan_id' => $loan->id,
                'group_member_id' => $loan->group_member_id,
                'payment_method_id' => $paymentMethodId,
                'payment_date' => $date->toDateString(),
                'amount' => $entry['amount'],
                'external_reference' => $entry['external_reference'],
                'repayment_number' => 'PENDING-'.uniqid(),
                'status' => 'pending',
                'received_by' => $user->id,
            ]);
            $repayment->update(['repayment_number' => sprintf('LR-%d-%06d', $date->year, $repayment->id)]);

            return $repayment;
        }, $entries));
    }
}
