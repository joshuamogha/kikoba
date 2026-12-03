<?php

namespace App\Http\Resources\Api\V1;

use App\Models\UserManagement\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * @mixin Group
 */
class GroupResource extends JsonResource
{
    /**
     * A group the person belongs to, with their own membership in it. Expects the person's membership loaded as `groupMembers`
     * (with its roles).
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $member = $this->groupMembers->first();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'currency' => $this->currency,
            'member' => [
                'id' => $member->id,
                'member_number' => $member->member_number,
                'status' => $member->membership_status,
                'joined_at' => $member->joined_at === null ? null : Carbon::parse($member->joined_at)->toDateString(),
                'roles' => $member->groupMemberRoles->pluck('groupRole.name')->filter()->unique()->values(),
            ],
        ];
    }
}
