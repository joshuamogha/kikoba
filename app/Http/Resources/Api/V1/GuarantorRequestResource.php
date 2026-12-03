<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LoanManagement\LoanGuarantor;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanGuarantor
 */
class GuarantorRequestResource extends JsonResource
{
    /**
     * A request for the person to guarantee someone's loan. Expects loanApplication.groupMember and loanApplication.loanProduct loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $application = $this->loanApplication;

        return [
            'id' => $this->id,
            'borrower' => ['name' => $application->groupMember->name, 'member_number' => $application->groupMember->member_number],
            'application_number' => $application->application_number,
            'product' => $application->loanProduct->name,
            'loan_amount' => Money::decimal(Money::cents($application->requested_amount)),
            'guaranteed_amount' => Money::decimal(Money::cents($this->guaranteed_amount)),
            'status' => $this->status,
            'application_status' => $application->status,
            'can_respond' => $this->status === 'pending' && $application->status === 'submitted',
            'remarks' => $this->remarks,
            'responded_at' => $this->responded_at?->toDateTimeString(),
        ];
    }
}
