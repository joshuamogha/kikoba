<?php

namespace App\Http\Resources\Api\V1;

use App\Models\LoanManagement\LoanProduct;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin LoanProduct
 */
class LoanProductResource extends JsonResource
{
    /**
     * A loan product a member can apply for. Expects loanProductRanges loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'minimum_amount' => Money::decimal(Money::cents($this->minimum_amount)),
            'maximum_amount' => $this->maximum_amount === null ? null : Money::decimal(Money::cents($this->maximum_amount)),
            'interest_rate' => (string) $this->interest_rate,
            'interest_period' => $this->interest_period,
            'repayment_mode' => $this->repayment_mode,
            'minimum_duration_months' => $this->minimum_duration_months,
            'maximum_duration_months' => $this->maximum_duration_months,
            'guarantors_required' => $this->guarantors_required,
            'ranges' => $this->loanProductRanges->map(fn ($range) => [
                'minimum_amount' => Money::decimal(Money::cents($range->minimum_amount)),
                'maximum_amount' => $range->maximum_amount === null ? null : Money::decimal(Money::cents($range->maximum_amount)),
                'duration_months' => $range->duration_months,
            ])->values(),
        ];
    }
}
