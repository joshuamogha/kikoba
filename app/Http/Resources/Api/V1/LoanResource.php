<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LoanManagement\Loan;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Loan
 */
class LoanResource extends JsonResource
{
    /**
     * One of the person's own loans. Expects loanProduct loaded; the installments and repayments are added when they are loaded too.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $money = fn ($amount): string => Money::decimal(Money::cents($amount));

        return [
            'id' => $this->id,
            'number' => $this->loan_number,
            'product' => $this->loanProduct->name,
            'principal' => $money($this->principal_amount),
            'interest' => $money($this->interest_amount),
            'penalty' => $money($this->penalty_amount),
            'total_payable' => $money($this->total_payable),
            'paid' => $money($this->amount_paid),
            'balance' => $money($this->outstanding_balance),
            'interest_rate' => (string) $this->interest_rate,
            'disbursement_date' => $this->disbursement_date->toDateString(),
            'maturity_date' => $this->maturity_date?->toDateString(),
            'status' => $this->status,
            'installments' => $this->whenLoaded('loanInstallments', fn () => $this->loanInstallments->map(fn ($installment) => [
                'number' => $installment->installment_number,
                'due_date' => $installment->due_date->toDateString(),
                'principal' => $money($installment->principal_due),
                'interest' => $money($installment->interest_due),
                'penalty' => $money($installment->penalty_due),
                'total_due' => $money($installment->total_due),
                'paid' => $money($installment->total_paid),
                'status' => $installment->status,
            ])->values()),
            'repayments' => $this->whenLoaded('loanRepayments', fn () => $this->loanRepayments->map(fn ($repayment) => [
                'number' => $repayment->repayment_number,
                'date' => $repayment->payment_date->toDateString(),
                'amount' => $money($repayment->amount),
                'method' => $repayment->isShareOutOffset() ? null : $repayment->paymentMethod?->name,
                'is_share_out_deduction' => $repayment->isShareOutOffset(),
                'status' => $repayment->status,
            ])->values()),
        ];
    }
}
