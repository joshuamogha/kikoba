<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\Manage\Concerns\RunsWebActions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\UserManagement\GroupMemberController;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use Illuminate\Http\JsonResponse;

/**
 * The group's members, for its leaders (Chairperson, Vice Chairperson, Secretary): the website's own rules for adding, editing, linking
 * and changing the status of a member apply.
 */
class MemberController extends Controller
{
    use RunsWebActions;

    public function index(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'index', ['group' => $group]);
    }

    public function lookup(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'lookup', ['group' => $group]);
    }

    public function store(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'store', ['group' => $group]);
    }

    public function update(Group $group, GroupMember $groupMember): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'update', ['group' => $group, 'groupMember' => $groupMember]);
    }

    public function link(Group $group, GroupMember $groupMember): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'link', ['group' => $group, 'groupMember' => $groupMember]);
    }

    public function updateStatus(Group $group, GroupMember $groupMember): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'updateStatus', ['group' => $group, 'groupMember' => $groupMember]);
    }

    public function destroy(Group $group, GroupMember $groupMember): JsonResponse
    {
        return $this->viaWeb(GroupMemberController::class, 'destroy', ['group' => $group, 'groupMember' => $groupMember]);
    }
}
