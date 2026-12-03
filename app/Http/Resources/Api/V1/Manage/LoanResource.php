<?php

namespace App\Http\Resources\Api\V1\Manage;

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
     * Any member's loan, for the leaders. Expects groupMember and loanProduct loaded; the schedule and repayments when asked for.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->loan_number,
            'member' => ['id' => $this->groupMember->id, 'name' => $this->groupMember->name, 'member_number' => $this->groupMember->member_number],
            'product' => $this->loanProduct->name,
            'principal' => Money::decimal(Money::cents($this->principal_amount)),
            'interest' => Money::decimal(Money::cents($this->interest_amount)),
            'penalty' => Money::decimal(Money::cents($this->penalty_amount)),
            'total_payable' => Money::decimal(Money::cents($this->total_payable)),
            'paid' => Money::decimal(Money::cents($this->amount_paid)),
            'balance' => Money::decimal(Money::cents($this->outstanding_balance)),
            'disbursed_on' => $this->disbursement_date->toDateString(),
            'matures_on' => $this->maturity_date->toDateString(),
            'status' => $this->status,
            'installments' => $this->whenLoaded('loanInstallments', fn () => $this->loanInstallments->map(fn ($installment) => [
                'number' => $installment->installment_number,
                'due_date' => $installment->due_date->toDateString(),
                'total_due' => Money::decimal(Money::cents($installment->total_due)),
                'paid' => Money::decimal(Money::cents($installment->total_paid)),
                'status' => $installment->status,
            ])->values()),
            'repayments' => $this->whenLoaded('loanRepayments', fn () => RepaymentResource::collection($this->loanRepayments)->resolve()),
        ];
    }
}
