<?php

namespace App\Http\Resources\Api\V1\Manage;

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
     * Any member's application, for the leaders. Expects groupMember, loanProduct, loanGuarantors.groupMember and loan loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $accepted = $this->loanGuarantors->where('status', 'accepted')->count();
        $required = $this->loanProduct->guarantors_required;

        return [
            'id' => $this->id,
            'number' => $this->application_number,
            'member' => ['id' => $this->groupMember->id, 'name' => $this->groupMember->name, 'member_number' => $this->groupMember->member_number],
            'product' => $this->loanProduct->name,
            'requested_amount' => Money::decimal(Money::cents($this->requested_amount)),
            'approved_amount' => $this->approved_amount === null ? null : Money::decimal(Money::cents($this->approved_amount)),
            'purpose' => $this->purpose,
            'duration_months' => $this->duration_months,
            'interest_rate' => $this->interest_rate,
            'date' => $this->application_date->toDateString(),
            'status' => $this->status,
            'rejection_reason' => $this->rejection_reason,
            'guarantors_accepted' => $accepted,
            'guarantors_required' => $required,
            'guarantors' => $this->loanGuarantors->map(fn ($guarantor) => [
                'id' => $guarantor->id,
                'name' => $guarantor->groupMember->name,
                'member_number' => $guarantor->groupMember->member_number,
                'amount' => Money::decimal(Money::cents($guarantor->guaranteed_amount)),
                'status' => $guarantor->status,
                'remarks' => $guarantor->remarks,
            ])->values(),
            'can_approve' => $this->status === 'submitted' && $accepted >= $required,
            'can_reject' => $this->status === 'submitted',
            'can_disburse' => $this->status === 'approved' && $this->loan === null,
            'loan_id' => $this->loan?->id,
        ];
    }
}
