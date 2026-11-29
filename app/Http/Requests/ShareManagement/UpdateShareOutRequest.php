<?php

namespace App\Http\Requests\ShareManagement;

use App\Models\PaymentManagement\FinancialCycle;

class UpdateShareOutRequest extends ShareOutSettingsRequest
{
    public function cycle(): ?FinancialCycle
    {
        return $this->route('share_out')->financialCycle;
    }

    /**
     * Without new settings, the draft is recalculated with the ones it has.
     */
    public function settings(): ?array
    {
        return $this->validated('settings') ?? $this->route('share_out')->settings;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'calculation_date' => ['nullable', 'date', 'before_or_equal:'.$this->route('group')->todayDate()],
            ...$this->settingsRules(required: false),
        ];
    }
}
