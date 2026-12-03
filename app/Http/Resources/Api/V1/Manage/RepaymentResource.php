<?php

namespace App\Http\Resources\Api\V1\Manage;

use App\Models\LoanManagement\LoanRepayment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanRepayment
 */
class RepaymentResource extends JsonResource
{
    /**
     * Expects loan, groupMember and paymentMethod loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $offset = $this->isShareOutOffset();

        return [
            'id' => $this->id,
            'number' => $this->repayment_number,
            'loan_id' => $this->loan_id,
            'loan_number' => $this->whenLoaded('loan', fn () => $this->loan->loan_number),
            'member' => $this->whenLoaded('groupMember', fn () => $this->groupMember->name),
            'date' => $this->payment_date->toDateString(),
            'amount' => Money::decimal(Money::cents($this->amount)),
            'principal' => Money::decimal(Money::cents($this->principal_amount)),
            'interest' => Money::decimal(Money::cents($this->interest_amount)),
            'penalty' => Money::decimal(Money::cents($this->penalty_amount)),
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => $this->whenLoaded('paymentMethod', fn () => $this->paymentMethod?->name),
            'reference' => $this->external_reference,
            'status' => $this->status,
            'is_share_out_offset' => $offset,
            'can_approve' => $this->status === 'pending',
            'can_edit' => ! $offset,
        ];
    }
}
