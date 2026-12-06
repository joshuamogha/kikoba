<?php

namespace App\Actions\UserManagement;

use App\Models\UserManagement\GroupMember;

class BuildMemberExport
{
    /**
     * The columns a members export can contain: label, whether it is an amount (and so totalled), and how to read it from a
     * member. Members must be loaded with user, membershipType and active groupMemberRoles.groupRole, and with the shares_count
     * and shares_amount sums.
     *
     * @return array<string, array{label: string, amount: bool, value: callable(GroupMember): (string|float|null)}>
     */
    public static function columns(): array
    {
        return [
            'member_number' => ['label' => 'Member number', 'amount' => false, 'value' => fn (GroupMember $row) => $row->member_number],
            'name' => ['label' => 'Name', 'amount' => false, 'value' => fn (GroupMember $row) => $row->name],
            'phone_number' => ['label' => 'Phone', 'amount' => false, 'value' => fn (GroupMember $row) => $row->phone_number],
            'email' => ['label' => 'Email', 'amount' => false, 'value' => fn (GroupMember $row) => $row->user?->email],
            'membership_type' => ['label' => 'Membership type', 'amount' => false, 'value' => fn (GroupMember $row) => $row->membershipType->name],
            'roles' => ['label' => 'Roles', 'amount' => false, 'value' => fn (GroupMember $row) => $row->groupMemberRoles->map(fn ($assignment) => $assignment->groupRole->name)->implode(', ')],
            'status' => ['label' => 'Status', 'amount' => false, 'value' => fn (GroupMember $row) => ucfirst($row->membership_status)],
            'joined_at' => ['label' => 'Joined', 'amount' => false, 'value' => fn (GroupMember $row) => ($row->joined_at === null ? null : substr((string) $row->joined_at, 0, 10))],
            'left_at' => ['label' => 'Left', 'amount' => false, 'value' => fn (GroupMember $row) => ($row->left_at === null ? null : substr((string) $row->left_at, 0, 10))],
            'exit_reason' => ['label' => 'Exit reason', 'amount' => false, 'value' => fn (GroupMember $row) => $row->exit_reason],
            'shares_count' => ['label' => 'Shares', 'amount' => true, 'value' => fn (GroupMember $row) => (float) ($row->shares_count ?? 0)],
            'shares_amount' => ['label' => 'Shares value', 'amount' => true, 'value' => fn (GroupMember $row) => (float) ($row->shares_amount ?? 0)],
        ];
    }
}
