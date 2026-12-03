<?php

namespace App\Actions\LoanManagement;

use App\Models\LoanManagement\LoanRepayment;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ChangeLoanRepayment
{
    public const OFFSET_MESSAGE = 'This repayment was deducted from a share out, so it cannot be changed or deleted.';

    public function __construct(private RebuildLoanPayments $rebuild) {}

    /**
     * Correct a repayment (date, amount, method, reference). An approved repayment is re-applied to the loan, so the installments,
     * balance and status follow, and its logged payment transaction is updated.
     *
     * @param  array<string, mixed>  $attributes  payment_method_id, payment_date, amount, external_reference
     *
     * @throws InvalidArgumentException when the repayment was deducted from a share out
     */
    public function update(LoanRepayment $repayment, array $attributes): LoanRepayment
    {
        throw_if($repayment->isShareOutOffset(), InvalidArgumentException::class, self::OFFSET_MESSAGE);

        DB::transaction(function () use ($repayment, $attributes): void {
            $repayment->update($attributes);

            if ($repayment->status === 'approved') {
                $repayment->paymentTransactions()->update([
                    'payment_method_id' => $repayment->payment_method_id,
                    'amount' => $repayment->amount,
                    'provider_transaction_id' => $repayment->external_reference,
                ]);

                $this->rebuild->handle($repayment->loan);
            }
        });

        return $repayment->refresh();
    }

    /**
     * Delete a repayment. An approved one also leaves the loan's schedule, which is worked out again from the repayments that remain.
     *
     * @throws InvalidArgumentException when the repayment was deducted from a share out
     */
    public function delete(LoanRepayment $repayment): void
    {
        throw_if($repayment->isShareOutOffset(), InvalidArgumentException::class, self::OFFSET_MESSAGE);

        DB::transaction(function () use ($repayment): void {
            $loan = $repayment->loan;
            $wasApproved = $repayment->status === 'approved';

            $repayment->paymentTransactions()->delete();
            $repayment->delete();

            if ($wasApproved) {
                $this->rebuild->handle($loan);
            }
        });
    }
}
