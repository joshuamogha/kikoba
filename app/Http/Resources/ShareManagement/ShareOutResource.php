<?php

namespace App\Http\Resources\ShareManagement;

use App\Models\ShareManagement\ShareOut;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ShareOut
 */
class ShareOutResource extends JsonResource
{
    /**
     * Transform the resource into an array. Member rows are only present when they were loaded for this viewer.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        // History is shown in the group's own time.
        $timezone = $this->resource->relationLoaded('events') ? $this->resource->group()->value('timezone') : null;

        return [
            'id' => $this->id,
            'share_out_number' => $this->share_out_number,
            'status' => $this->status,
            'payout_status' => $this->payout_status,
            'posted_at' => $this->posted_at?->toDateString(),
            'reversed_at' => $this->reversed_at?->toDateString(),
            'reversal_reason' => $this->reversal_reason,
            'reversed_by' => $this->whenLoaded('reverser', fn () => $this->reverser?->name),
            'discrepancies' => $this->discrepancies ?? [],
            'calculated_by' => $this->whenLoaded('calculator', fn () => $this->calculator->name),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->name),
            'posted_by' => $this->whenLoaded('poster', fn () => $this->poster?->name),
            'history' => $this->whenLoaded('events', fn () => $this->events->map(fn ($event) => [
                'id' => $event->id,
                'action' => $event->action,
                'by' => $event->user->name,
                'at' => $event->created_at->setTimezone($timezone)->format('Y-m-d H:i'),
                'note' => $event->note,
            ])),
            'calculation_date' => $this->calculation_date->toDateString(),
            'approved_at' => $this->approved_at?->toDateString(),
            'completed_at' => $this->completed_at?->toDateString(),
            'settings' => $this->settings,
            'blockers' => $this->blockers ?? [],
            'cutoff_date' => $this->cutoff_date?->toDateString(),
            'payout_date' => $this->payout_date?->toDateString(),
            'group' => $this->whenLoaded('group', fn () => ['id' => $this->group->id, 'name' => $this->group->name]),
            'url' => route('groups.share-outs.show', [$this->group_id, $this->id]),
            'cycle' => [
                'id' => $this->financialCycle->id,
                'name' => $this->financialCycle->name,
                'start_date' => $this->financialCycle->start_date,
                'end_date' => $this->financialCycle->end_date,
            ],
            'totals' => [
                'savings' => (float) $this->total_savings,
                'other_funds' => (float) $this->total_other_entitlements,
                'shared_income' => (float) $this->total_shared_income,
                'undistributed_income' => (float) $this->undistributed_income,
                'share_value' => (float) $this->total_share_value,
                'interest_income' => (float) $this->total_interest_income,
                'other_income' => (float) $this->total_other_income,
                'fine_income' => (float) $this->total_fine_income,
                'expenses' => (float) $this->total_expenses,
                'distributable_profit' => (float) $this->distributable_profit,
                'distributable' => (float) $this->total_distributable,
                'payout' => (float) $this->total_payout,
                'rounding_difference' => (float) $this->rounding_difference,
                'computed_surplus' => (float) $this->computed_surplus,
                'reserve' => (float) $this->reserve_amount,
                'undistributed' => (float) $this->undistributed_profit,
                'capital_carried' => (float) $this->total_capital_carried,
            ],
            'members_count' => $this->whenCounted('memberShareOuts'),
            'amount_paid' => $this->whenAggregated('memberShareOuts', 'amount_paid', 'sum', fn ($value) => (float) $value),
            'members' => MemberShareOutResource::collection($this->whenLoaded('memberShareOuts')),
        ];
    }
}
