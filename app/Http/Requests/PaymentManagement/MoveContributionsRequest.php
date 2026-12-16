<?php

namespace App\Http\Requests\PaymentManagement;

use App\Models\PaymentManagement\FinancialCycle;
use Illuminate\Validation\Rule;

class MoveContributionsRequest extends GroupScopedRequest
{
    /**
     * The cycle moved from must belong to the group the request names.
     */
    public function authorize(): bool
    {
        abort_unless($this->route('financial_cycle')->group_id === $this->integer('group_id'), 404);

        return parent::authorize();
    }

    /**
     * A GET previews the contributions; a POST moves the chosen ones.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'target_cycle_id' => ['required', 'integer', Rule::exists('financial_cycles', 'id')->where('group_id', $this->group()->id)],
            'paid_from' => ['nullable', 'date_format:Y-m-d'],
            ...$this->isMethod('post') ? [
                'contribution_ids' => ['required', 'array', 'min:1'],
                'contribution_ids.*' => ['integer'],
            ] : [],
        ];
    }

    public function target(): FinancialCycle
    {
        return FinancialCycle::query()->findOrFail($this->integer('target_cycle_id'));
    }
}
