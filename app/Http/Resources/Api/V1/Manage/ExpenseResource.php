<?php

namespace App\Http\Resources\Api\V1\Manage;

use App\Models\PaymentManagement\GroupExpense;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GroupExpense
 */
class ExpenseResource extends JsonResource
{
    /**
     * Expects groupFund, groupExpenseCategory and paymentMethod loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->expense_number,
            'date' => $this->expense_date->toDateString(),
            'description' => $this->description,
            'payee' => $this->payee_name,
            'amount' => Money::decimal(Money::cents($this->amount)),
            'status' => $this->status,
            'fund' => $this->groupFund?->name,
            'category' => $this->groupExpenseCategory?->name,
            'payment_method' => $this->paymentMethod?->name,
            'can_approve' => $this->status === 'draft',
            'can_pay' => $this->status === 'approved',
        ];
    }
}
