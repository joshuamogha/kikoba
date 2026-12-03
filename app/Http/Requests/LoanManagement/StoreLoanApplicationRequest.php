<?php

namespace App\Http\Requests\LoanManagement;

use App\Actions\LoanManagement\CheckLoanEligibility;
use App\Http\Requests\PaymentManagement\GroupScopedRequest;
use App\Models\LoanManagement\LoanProduct;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLoanApplicationRequest extends GroupScopedRequest
{
    /**
     * Members may apply for themselves; leaders and the Treasurer may apply for anyone.
     */
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->group());
    }

    private function canManage(): bool
    {
        return $this->user()->can('manageLoans', $this->group());
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $own = $this->group()->groupMembers()->where('user_id', $this->user()->id)->where('membership_status', 'active')->value('id');

        return [
            'group_member_id' => [
                'required', 'integer',
                $this->inGroup('group_members', 'membership_status', 'active'),
                ...($this->canManage() ? [] : [Rule::in([$own])]),
            ],
            'loan_product_id' => ['required', 'integer', $this->inGroup('loan_products', 'status', 'active')],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'purpose' => ['required', 'string', 'max:1000'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
        ];
    }

    /**
     * Amount and duration must fit the product, and the member must be eligible.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $problems = app(CheckLoanEligibility::class)->handle(
                $this->group(),
                LoanProduct::query()->findOrFail($this->integer('loan_product_id')),
                $this->integer('group_member_id'),
                (float) $this->input('requested_amount'),
                $this->filled('duration_months') ? $this->integer('duration_months') : null,
            );

            foreach ($problems as [$field, $message]) {
                $validator->errors()->add($field, $message);
            }
        }];
    }
}
