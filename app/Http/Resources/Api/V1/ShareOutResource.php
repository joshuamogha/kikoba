<?php

namespace App\Http\Resources\Api\V1;

use App\Models\ShareManagement\MemberShareOut;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin MemberShareOut
 */
class ShareOutResource extends JsonResource
{
    /**
     * What the person receives from a share-out and how much of it has been paid. Expects shareOut.financialCycle and shareOutPayments.paymentMethod loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $money = fn ($amount): string => Money::decimal(Money::cents($amount));

        return [
            'id' => $this->id,
            'number' => $this->shareOut->share_out_number,
            'cycle' => $this->shareOut->financialCycle?->name,
            'shares' => $this->number_of_shares,
            'savings' => $money($this->total_savings),
            'share_value' => $money($this->share_value),
            'profit' => $money($this->profit_amount),
            'other_entitlements' => $money($this->other_entitlements),
            'shared_income' => $money($this->shared_income),
            'loan_deduction' => $money($this->loan_deduction),
            'fine_deduction' => $money($this->fine_deduction),
            'other_deductions' => $money($this->other_deductions),
            'net_payable' => $money($this->net_payable),
            'payout' => $money($this->payout_amount),
            'paid' => $money($this->amount_paid),
            'balance' => Money::decimal(max(0, Money::cents($this->payout_amount) - Money::cents($this->amount_paid))),
            'status' => $this->status,
            'paid_at' => $this->paid_at?->toDateString(),
            'payments' => $this->shareOutPayments->where('status', 'paid')->map(fn ($payment) => [
                'number' => $payment->payment_number,
                'date' => $payment->payment_date->toDateString(),
                'amount' => $money($payment->amount),
                'method' => $payment->paymentMethod?->name,
            ])->values(),
        ];
    }
}
