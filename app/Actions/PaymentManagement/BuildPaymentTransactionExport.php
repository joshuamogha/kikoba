<?php

namespace App\Actions\PaymentManagement;

use App\Models\PaymentManagement\PaymentTransaction;

class BuildPaymentTransactionExport
{
    /**
     * The columns a payment transactions export can contain: label, whether it is an amount (and so totalled), and how to read it
     * from a transaction. Transactions must be loaded with paymentMethod and groupMember.
     *
     * @return array<string, array{label: string, amount: bool, value: callable(PaymentTransaction): (string|float|null)}>
     */
    public static function columns(): array
    {
        return [
            'transaction_number' => ['label' => 'Transaction number', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->transaction_number],
            'date' => ['label' => 'Date', 'amount' => false, 'value' => fn (PaymentTransaction $row) => ($row->completed_at ?? $row->initiated_at ?? $row->created_at)->toDateString()],
            'type' => ['label' => 'Type', 'amount' => false, 'value' => fn (PaymentTransaction $row) => ucfirst(str_replace('_', ' ', $row->transaction_type))],
            'member' => ['label' => 'Member', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->groupMember?->name],
            'payment_method' => ['label' => 'Payment method', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->paymentMethod?->name],
            'provider_transaction_id' => ['label' => 'Provider reference', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->provider_transaction_id],
            'amount' => ['label' => 'Amount', 'amount' => true, 'value' => fn (PaymentTransaction $row) => (float) $row->amount],
            'currency' => ['label' => 'Currency', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->currency],
            'status' => ['label' => 'Status', 'amount' => false, 'value' => fn (PaymentTransaction $row) => ucfirst($row->status)],
            'failure_reason' => ['label' => 'Failure reason', 'amount' => false, 'value' => fn (PaymentTransaction $row) => $row->failure_reason],
        ];
    }
}
