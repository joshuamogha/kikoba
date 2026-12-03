<?php

namespace App\Http\Resources\Api\V1\Manage;

use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin FinancialCycle
 */
class CycleResource extends JsonResource
{
    /**
     * Expects contributionFrequency loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'number' => $this->cycle_number,
            'start_date' => $this->start_date->toDateString(),
            'end_date' => $this->end_date->toDateString(),
            'status' => $this->status,
            'frequency_id' => $this->contribution_frequency_id,
            'frequency' => $this->contributionFrequency?->name,
            'can_open' => in_array($this->status, ['draft', 'closed'], true),
            'can_close' => $this->status === 'open',
            'can_edit' => $this->status !== 'closed',
        ];
    }
}
