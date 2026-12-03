<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ShareManagement\MemberShareTransaction;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MemberShareTransaction
 */
class ShareTransactionResource extends JsonResource
{
    /**
     * A purchase, return or reversal of the person's own shares. Expects financialCycle loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->transaction_number,
            'type' => $this->transaction_type,
            'shares' => $this->number_of_shares,
            'price_per_share' => Money::decimal(Money::cents($this->price_per_share)),
            'amount' => Money::decimal(Money::cents($this->total_amount)),
            'date' => $this->transaction_date->toDateString(),
            'period' => ($this->period_start ?? $this->transaction_date)->format('Y-m'),
            'cycle' => $this->financialCycle?->name,
            'reason' => $this->reason,
        ];
    }
}
