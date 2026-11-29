<?php

namespace App\Http\Requests\ShareManagement;

use App\Models\ShareManagement\MemberShareTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreShareAdjustmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manageShareOuts', $this->route('group'));
    }

    /**
     * A return needs the number of shares and how the member is paid. A reversal cancels what is left of the purchase.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $group = $this->route('group');
        $purchase = $this->route('member_share_transaction');

        return [
            'type' => ['required', Rule::in([MemberShareTransaction::RETURN, MemberShareTransaction::REVERSAL])],
            'number_of_shares' => ['required_if:type,'.MemberShareTransaction::RETURN, 'nullable', 'integer', 'min:1'],
            'transaction_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$purchase->transaction_date->toDateString(), 'before_or_equal:'.$group->todayDate()],
            'payment_method_id' => ['required_if:type,'.MemberShareTransaction::RETURN, 'nullable', 'integer', Rule::exists('payment_methods', 'id')->where('group_id', $group->id)],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
