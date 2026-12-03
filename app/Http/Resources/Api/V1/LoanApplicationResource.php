<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LoanManagement\LoanApplication;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanApplication
 */
class LoanApplicationResource extends JsonResource
{
    /**
     * One of the person's own applications. Expects loanProduct, loanGuarantors.groupMember and loan loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->application_number,
            'product' => $this->loanProduct->name,
            'requested_amount' => Money::decimal(Money::cents($this->requested_amount)),
            'approved_amount' => $this->approved_amount === null ? null : Money::decimal(Money::cents($this->approved_amount)),
            'purpose' => $this->purpose,
            'duration_months' => $this->duration_months,
            'end_date' => $this->endDate(),
            'end_date_is_expected' => $this->loan === null,
            'interest_rate' => (string) $this->interest_rate,
            'date' => $this->application_date->toDateString(),
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'guarantors_required' => $this->loanProduct->guarantors_required,
            'guarantors' => $this->loanGuarantors->map(fn ($guarantor) => [
                'id' => $guarantor->id,
                'name' => $guarantor->groupMember->name,
                'member_number' => $guarantor->groupMember->member_number,
                'amount' => Money::decimal(Money::cents($guarantor->guaranteed_amount)),
                'status' => $guarantor->status,
            ])->values(),
        ];
    }
}
