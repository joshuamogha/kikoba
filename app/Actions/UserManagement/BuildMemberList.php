<?php

namespace App\Actions\UserManagement;

use App\Http\Resources\UserManagement\GroupMemberResource;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupRole;
use App\Models\UserManagement\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BuildMemberList
{
    /**
     * The group's members as one page of JSON, with the search and status filters, their roles and share totals. Those who
     * manage the group also get what the actions need: the membership types and the roles that can be given.
     */
    public function handle(Request $request, Group $group, bool $canManage): JsonResponse
    {
        $request->attributes->set('can_manage', $canManage);

        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $holdings = fn ($query) => $query->holdings();

        $members = $group->groupMembers()
            ->withSum(['memberShareTransactions as shares_count' => $holdings], MemberShareTransaction::signed('number_of_shares'))
            ->withSum(['memberShareTransactions as shares_amount' => $holdings], MemberShareTransaction::signed('total_amount'))
            ->with([
                'user:id,email',
                'membershipType:id,name',
                'groupMemberRoles' => fn ($query) => $query->active()->with('groupRole:id,name'),
            ])
            ->when(in_array($status, ['active', 'suspended', 'exited'], true), fn ($query) => $query->where('membership_status', $status))
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('member_number', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('phone_number', 'like', '%'.User::phoneSearchTerm($search).'%')
                ->orWhereHas('user', fn ($user) => $user->where('email', 'like', "%{$search}%"))))
            ->orderBy('member_number')
            ->paginate(15)
            ->withQueryString();

        return GroupMemberResource::collection($members)->additional([
            'can_manage' => $canManage,
            'options' => $canManage ? $this->options($group) : null,
        ])->response();
    }

    /**
     * What the member actions need to offer: the membership types and the roles that can be given.
     *
     * @return array{membership_types: array<int, array{value: int, label: string}>, assignable_roles: array<int, array{id: int, name: string, custom: bool}>}
     */
    public function options(Group $group): array
    {
        return [
            'membership_types' => $group->membershipTypes()->where('is_active', true)->orderBy('display_order')->orderBy('id')->get(['id', 'name'])
                ->map(fn ($type) => ['value' => $type->id, 'label' => $type->name])->all(),
            'assignable_roles' => GroupRole::query()
                ->where('status', 'active')
                ->where('name', '!=', GroupRole::MEMBER)
                ->where(fn ($query) => $query->whereNull('group_id')->orWhere('group_id', $group->id))
                ->orderByRaw('group_id is not null')
                ->orderBy('id')
                ->get()
                ->map(fn (GroupRole $role) => ['id' => $role->id, 'name' => $role->name, 'custom' => $role->group_id !== null])
                ->all(),
        ];
    }
}
