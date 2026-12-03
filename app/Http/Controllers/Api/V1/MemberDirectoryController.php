<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Models\UserManagement\Group;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MemberDirectoryController extends Controller
{
    use ActsAsMember;

    /**
     * Find fellow members by name or member number, to name one as a guarantor. Only the name and number are shown, never a phone
     * number, and the person themselves is left out.
     */
    public function index(Request $request, Group $group): JsonResponse
    {
        $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']]);

        $search = trim($request->string('q')->toString());

        $members = $group->groupMembers()
            ->where('membership_status', 'active')
            ->whereKeyNot($this->member($request)->id)
            ->where(fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('member_number', 'like', "%{$search}%"))
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'name', 'member_number']);

        return response()->json(['data' => $members->map(fn ($member) => ['id' => $member->id, 'name' => $member->name, 'member_number' => $member->member_number])->values()]);
    }
}
