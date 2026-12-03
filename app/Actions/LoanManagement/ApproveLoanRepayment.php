<?php

namespace App\Actions\LoanManagement;

use App\Actions\PaymentManagement\RecordPaymentTransaction;
use App\Models\LoanManagement\Loan;
use App\Models\LoanManagement\LoanRepayment;
use App\Models\UserManagement\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ApproveLoanRepayment
{
    public function __construct(private AllocateLoanRepayment $allocate, private RecordPaymentTransaction $record) {}

    /**
     * Approve a pending repayment: apply it to the installments and log the payment. The loan is locked, so two leaders approving
     * at once cannot overpay it.
     *
     * @throws InvalidArgumentException when it is not pending or is more than the loan still owes
     */
    public function handle(LoanRepayment $repayment, User $approver): LoanRepayment
    {
        DB::transaction(function () use ($repayment, $approver): void {
            $loan = Loan::query()->lockForUpdate()->findOrFail($repayment->loan_id);
            $repayment->refresh();

            throw_if($repayment->status !== 'pending', InvalidArgumentException::class, 'Only a pending repayment can be approved.');
            throw_if((float) $repayment->amount > (float) $loan->outstanding_balance, InvalidArgumentException::class, 'The repayment is more than the loan\'s outstanding balance.');

            $repayment->update(['status' => 'approved', 'approved_by' => $approver->id, 'approved_at' => now()]);
            $this->allocate->handle($repayment);
            $this->record->handle($repayment, $approver);
        });

        return $repayment;
    }
}
