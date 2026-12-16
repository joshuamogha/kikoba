<?php

namespace App\Http\Resources\Api\V1\Manage;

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
     * Any member's contribution, for the leaders. Expects groupMember, paymentMethod, contributionItems.groupFund, financialCycle,
     * receiver, approver and shareTransactions loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $shareLinked = $this->shareTransactions->isNotEmpty();

        return [
            'id' => $this->id,
            'number' => $this->contribution_number,
            'date' => $this->contribution_date->toDateString(),
            'period' => ($this->contributionItems->first()?->period_start ?? $this->contribution_date)->format('Y-m'),
            'total' => Money::decimal(Money::cents($this->total_amount)),
            'status' => $this->status,
            'member' => ['id' => $this->groupMember->id, 'name' => $this->groupMember->name, 'member_number' => $this->groupMember->member_number],
            'payment_method_id' => $this->payment_method_id,
            'payment_method' => $this->paymentMethod?->name,
            'cycle' => $this->financialCycle?->name,
            'reference' => $this->external_reference,
            'notes' => $this->notes,
            'received_by' => $this->receiver?->name,
            'approved_by' => $this->approver?->name,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'share_linked' => $shareLinked,
            'can_approve' => $this->status === 'pending',
            'can_edit' => ! $shareLinked && ! $this->isInClosedCycle(),
            'funds' => $this->contributionItems->map(fn ($item) => [
                'id' => $item->group_fund_id,
                'name' => $item->groupFund->name,
                'amount' => Money::decimal(Money::cents($item->amount)),
            ])->values(),
        ];
    }
}
