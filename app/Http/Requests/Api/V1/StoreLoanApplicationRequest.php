<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\LoanManagement\CheckLoanEligibility;
use App\Models\LoanManagement\LoanProduct;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreLoanApplicationRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A person applies for themselves only, so there is no member in the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'loan_product_id' => ['required', 'integer', Rule::exists('loan_products', 'id')->where('group_id', $this->route('group')->id)->where('status', 'active')],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'purpose' => ['required', 'string', 'max:1000'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
        ];
    }

    /**
     * The amount and duration must fit the product, and the person must be allowed to borrow.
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
                $this->route('group'),
                LoanProduct::query()->findOrFail($this->integer('loan_product_id')),
                $this->attributes->get('member')->id,
                (float) $this->input('requested_amount'),
                $this->filled('duration_months') ? $this->integer('duration_months') : null,
            );

            foreach ($problems as [$field, $message]) {
                $validator->errors()->add($field === 'group_member_id' ? 'requested_amount' : $field, $message);
            }
        }];
    }
}
