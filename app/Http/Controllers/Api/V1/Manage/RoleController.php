<?php

namespace App\Http\Controllers\Api\V1\Manage;

use App\Http\Controllers\Api\V1\Manage\Concerns\RunsWebActions;
use App\Http\Controllers\Controller;
use App\Http\Controllers\UserManagement\GroupMemberRoleController;
use App\Http\Controllers\UserManagement\GroupRoleController;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\GroupMemberRole;
use App\Models\UserManagement\GroupRole;
use Illuminate\Http\JsonResponse;

/**
 * The group's roles and who holds them, for its leaders.
 */
class RoleController extends Controller
{
    use RunsWebActions;

    public function index(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupRoleController::class, 'index', ['group' => $group]);
    }

    public function store(Group $group): JsonResponse
    {
        return $this->viaWeb(GroupRoleController::class, 'store', ['group' => $group]);
    }

    public function update(Group $group, GroupRole $groupRole): JsonResponse
    {
        return $this->viaWeb(GroupRoleController::class, 'update', ['group' => $group, 'groupRole' => $groupRole]);
    }

    public function destroy(Group $group, GroupRole $groupRole): JsonResponse
    {
        return $this->viaWeb(GroupRoleController::class, 'destroy', ['group' => $group, 'groupRole' => $groupRole]);
    }

    public function assign(Group $group, GroupMember $groupMember): JsonResponse
    {
        return $this->viaWeb(GroupMemberRoleController::class, 'store', ['group' => $group, 'groupMember' => $groupMember]);
    }

    public function remove(Group $group, GroupMember $groupMember, GroupMemberRole $groupMemberRole): JsonResponse
    {
        abort_unless($groupMemberRole->group_member_id === $groupMember->id, 404);

        return $this->viaWeb(GroupMemberRoleController::class, 'destroy', ['group' => $group, 'groupMember' => $groupMember, 'groupMemberRole' => $groupMemberRole]);
    }
}
