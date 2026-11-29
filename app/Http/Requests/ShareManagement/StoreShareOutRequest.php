<?php

namespace App\Http\Requests\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Validation\Rule;

class StoreShareOutRequest extends ShareOutSettingsRequest
{
    public function cycle(): ?FinancialCycle
    {
        return $this->route('group')->financialCycles()->find($this->integer('financial_cycle_id'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'financial_cycle_id' => ['required', 'integer', Rule::exists('financial_cycles', 'id')->where('group_id', $this->route('group')->id)],
            'calculation_date' => ['nullable', 'date', 'before_or_equal:'.$this->route('group')->todayDate()],
            ...$this->settingsRules(required: true),
        ];
    }
}
