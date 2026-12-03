<?php

namespace App\Http\Resources\Api\V1;

use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinancialCycle
 */
class CycleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'status' => $this->status,
            'is_current' => $this->start_date->lte(today()) && $this->end_date->gte(today()),
        ];
    }
}
