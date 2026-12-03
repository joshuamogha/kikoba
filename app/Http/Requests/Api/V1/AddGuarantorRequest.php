<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class AddGuarantorRequest extends FormRequest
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
            'group_member_id' => [
                'required', 'integer',
                Rule::exists('group_members', 'id')->where('group_id', $this->route('group')->id)->where('membership_status', 'active'),
                Rule::unique('loan_guarantors', 'group_member_id')->where('loan_application_id', (int) $this->route('loanApplication')),
            ],
            'guaranteed_amount' => ['required', 'numeric', 'gt:0', 'max:9999999999999999'],
        ];
    }

    /**
     * A person cannot guarantee their own loan.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->integer('group_member_id') === $this->attributes->get('member')->id) {
                $validator->errors()->add('group_member_id', __('messages.loan.own_guarantee'));
            }
        }];
    }
}
