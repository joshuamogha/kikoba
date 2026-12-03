<?php

namespace App\Http\Resources\Api\V1;

use App\Models\SettingManagement\MemberFine;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MemberFine
 */
class FineResource extends JsonResource
{
    /**
     * One of the person's own fines. Expects fineType loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->fine_number,
            'type' => $this->fineType?->name,
            'reason' => $this->reason,
            'date' => $this->fine_date->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'amount' => Money::decimal(Money::cents($this->amount)),
            'paid' => Money::decimal(Money::cents($this->amount_paid)),
            'balance' => Money::decimal(Money::cents($this->balance)),
            'status' => $this->status,
        ];
    }
}
