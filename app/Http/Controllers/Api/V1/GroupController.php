<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\ActsAsMember;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CycleResource;
use App\Http\Resources\Api\V1\GroupResource;
use App\Models\UserManagement\Group;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class GroupController extends Controller
{
    use ActsAsMember;

    /**
     * The groups the person belongs to, each with their own membership in it.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $groups = Group::query()
            ->whereHas('groupMembers', fn ($members) => $members->where('user_id', $request->user()->id))
            ->with(['groupMembers' => fn ($members) => $members->where('user_id', $request->user()->id)->with('groupMemberRoles.groupRole')])
            ->orderBy('name')
            ->get();

        return GroupResource::collection($groups);
    }

    /**
     * The financial cycles of a group, so the app can choose which one to look at.
     */
    public function cycles(Request $request, Group $group): AnonymousResourceCollection
    {
        return CycleResource::collection($this->cyclesOf($group));
    }
}
