<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\GroupIncome;

class BuildIncomeExport
{
    /**
     * The columns an incomes export can contain: label, whether it is an amount (and so totalled), and how to read it from an
     * income. Incomes must be loaded with groupFund, incomeCategory, paymentMethod and financialCycle.
     *
     * @return array<string, array{label: string, amount: bool, value: callable(GroupIncome): (string|float|null)}>
     */
    public static function columns(): array
    {
        return [
            'income_number' => ['label' => 'Income number', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->income_number],
            'income_date' => ['label' => 'Date', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->income_date->toDateString()],
            'description' => ['label' => 'Description', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->description],
            'fund' => ['label' => 'Fund', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->groupFund->name],
            'category' => ['label' => 'Category', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->incomeCategory->name],
            'payment_method' => ['label' => 'Payment method', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->paymentMethod?->name],
            'external_reference' => ['label' => 'Reference', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->external_reference],
            'financial_cycle' => ['label' => 'Financial cycle', 'amount' => false, 'value' => fn (GroupIncome $row) => $row->financialCycle?->name],
            'amount' => ['label' => 'Amount', 'amount' => true, 'value' => fn (GroupIncome $row) => (float) $row->amount],
            'status' => ['label' => 'Status', 'amount' => false, 'value' => fn (GroupIncome $row) => ucfirst($row->status)],
        ];
    }
}
