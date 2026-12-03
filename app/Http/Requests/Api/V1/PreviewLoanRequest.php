<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PreviewLoanRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'loan_product_id' => ['required', 'integer', Rule::exists('loan_products', 'id')->where('group_id', $this->route('group')->id)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:600'],
            'disbursement_date' => ['nullable', 'date'],
        ];
    }
}
