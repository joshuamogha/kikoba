<?php

namespace App\Http\Resources\Api\V1\Manage;

use App\Models\PaymentManagement\GroupIncome;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin GroupIncome
 */
class IncomeResource extends JsonResource
{
    /**
     * Expects groupFund, incomeCategory and paymentMethod loaded.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->income_number,
            'date' => $this->income_date->toDateString(),
            'description' => $this->description,
            'amount' => Money::decimal(Money::cents($this->amount)),
            'status' => $this->status,
            'fund' => $this->groupFund?->name,
            'category' => $this->incomeCategory?->name,
            'payment_method' => $this->paymentMethod?->name,
            'can_approve' => $this->status === 'pending',
        ];
    }
}
