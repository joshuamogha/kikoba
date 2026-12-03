<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PaymentManagement\Contribution;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Contribution
 */
class ContributionResource extends JsonResource
{
    /**
     * One of the person's own contributions. Expects contributionItems.groupFund, paymentMethod and financialCycle loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->contribution_number,
            'date' => $this->contribution_date->toDateString(),
            'period' => ($this->contributionItems->first()?->period_start ?? $this->contribution_date)->format('Y-m'),
            'total' => Money::decimal(Money::cents($this->total_amount)),
            'status' => $this->status,
            'payment_method' => $this->paymentMethod?->name,
            'cycle' => $this->financialCycle?->name,
            'reference' => $this->external_reference,
            'funds' => $this->contributionItems->map(fn ($item) => [
                'name' => $item->groupFund->name,
                'amount' => Money::decimal(Money::cents($item->amount)),
            ])->values(),
        ];
    }
}
