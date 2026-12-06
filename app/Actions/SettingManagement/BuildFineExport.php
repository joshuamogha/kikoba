<?php

namespace App\Actions\SettingManagement;

use App\Models\SettingManagement\MemberFine;

class BuildFineExport
{
    /**
     * The columns a fines export can contain: label, whether it is an amount (and so totalled), and how to read it from a fine.
     * Fines must be loaded with groupMember, fineType and financialCycle.
     *
     * @return array<string, array{label: string, amount: bool, value: callable(MemberFine): (string|float|null)}>
     */
    public static function columns(): array
    {
        return [
            'fine_number' => ['label' => 'Fine number', 'amount' => false, 'value' => fn (MemberFine $row) => $row->fine_number],
            'member' => ['label' => 'Member', 'amount' => false, 'value' => fn (MemberFine $row) => $row->groupMember->name],
            'member_number' => ['label' => 'Member number', 'amount' => false, 'value' => fn (MemberFine $row) => $row->groupMember->member_number],
            'fine_type' => ['label' => 'Fine type', 'amount' => false, 'value' => fn (MemberFine $row) => $row->fineType->name],
            'reason' => ['label' => 'Reason', 'amount' => false, 'value' => fn (MemberFine $row) => $row->reason],
            'fine_date' => ['label' => 'Fine date', 'amount' => false, 'value' => fn (MemberFine $row) => $row->fine_date->toDateString()],
            'due_date' => ['label' => 'Due date', 'amount' => false, 'value' => fn (MemberFine $row) => $row->due_date?->toDateString()],
            'financial_cycle' => ['label' => 'Financial cycle', 'amount' => false, 'value' => fn (MemberFine $row) => $row->financialCycle?->name],
            'amount' => ['label' => 'Amount', 'amount' => true, 'value' => fn (MemberFine $row) => (float) $row->amount],
            'amount_paid' => ['label' => 'Paid', 'amount' => true, 'value' => fn (MemberFine $row) => (float) $row->amount_paid],
            'balance' => ['label' => 'Balance', 'amount' => true, 'value' => fn (MemberFine $row) => (float) $row->balance],
            'status' => ['label' => 'Status', 'amount' => false, 'value' => fn (MemberFine $row) => ucfirst($row->status)],
            'waiver_reason' => ['label' => 'Waiver reason', 'amount' => false, 'value' => fn (MemberFine $row) => $row->waiver_reason],
        ];
    }
}
