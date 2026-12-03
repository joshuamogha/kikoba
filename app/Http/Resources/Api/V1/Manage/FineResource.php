<?php

namespace App\Http\Resources\Api\V1\Manage;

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
     * Any member's fine, for the leaders. Expects groupMember and fineType loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $open = in_array($this->status, ['pending', 'partial'], true);

        return [
            'id' => $this->id,
            'number' => $this->fine_number,
            'member' => ['id' => $this->groupMember->id, 'name' => $this->groupMember->name, 'member_number' => $this->groupMember->member_number],
            'type' => $this->fineType?->name,
            'reason' => $this->reason,
            'date' => $this->fine_date->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'amount' => Money::decimal(Money::cents($this->amount)),
            'paid' => Money::decimal(Money::cents($this->amount_paid)),
            'balance' => Money::decimal(Money::cents($this->balance)),
            'status' => $this->status,
            'waiver_reason' => $this->waiver_reason,
            'can_pay' => $open,
            'can_waive' => $open,
        ];
    }
}
