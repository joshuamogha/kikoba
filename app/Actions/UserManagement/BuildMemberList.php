<?php

namespace App\Actions\UserManagement;

use App\Http\Resources\UserManagement\GroupMemberResource;
use App\Models\ShareManagement\MemberShareTransaction;
use App\Models\UserManagement\Group;
use App\Models\UserManagement\GroupMember;
use App\Models\UserManagement\GroupRole;
use App\Models\UserManagement\User;
use App\Support\TableExport;
use Illuminate\Database\Eloquent\Relations\HasMany;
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

        $members = $this->query($request, $group)
            ->paginate(15)
            ->withQueryString();

        return GroupMemberResource::collection($members)->additional([
            'can_manage' => $canManage,
            'options' => $canManage ? [...$this->options($group), 'export_columns' => TableExport::options(BuildMemberExport::columns())] : null,
        ])->response();
    }

    /**
     * The group's members narrowed by the search and status filters, with their roles and share totals, by member number.
     *
     * @return HasMany<GroupMember, Group>
     */
    public function query(Request $request, Group $group): HasMany
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $holdings = fn ($query) => $query->holdings();

        return $group->groupMembers()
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
            ->orderBy('member_number');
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
