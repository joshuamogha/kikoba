<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\GroupExpense;

class BuildExpenseExport
{
    /**
     * The columns an expenses export can contain: label, whether it is an amount (and so totalled), and how to read it from an
     * expense. Expenses must be loaded with groupFund, groupExpenseCategory, paymentMethod and financialCycle.
     *
     * @return array<string, array{label: string, amount: bool, value: callable(GroupExpense): (string|float|null)}>
     */
    public static function columns(): array
    {
        return [
            'expense_number' => ['label' => 'Expense number', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->expense_number],
            'expense_date' => ['label' => 'Date', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->expense_date->toDateString()],
            'description' => ['label' => 'Description', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->description],
            'payee_name' => ['label' => 'Payee', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->payee_name],
            'fund' => ['label' => 'Fund', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->groupFund->name],
            'category' => ['label' => 'Category', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->groupExpenseCategory->name],
            'payment_method' => ['label' => 'Payment method', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->paymentMethod?->name],
            'external_reference' => ['label' => 'Reference', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->external_reference],
            'financial_cycle' => ['label' => 'Financial cycle', 'amount' => false, 'value' => fn (GroupExpense $row) => $row->financialCycle?->name],
            'amount' => ['label' => 'Amount', 'amount' => true, 'value' => fn (GroupExpense $row) => (float) $row->amount],
            'status' => ['label' => 'Status', 'amount' => false, 'value' => fn (GroupExpense $row) => ucfirst($row->status)],
        ];
    }
}
