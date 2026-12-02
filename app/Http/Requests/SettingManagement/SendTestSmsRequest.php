<?php

namespace App\Http\Requests\SettingManagement;

use App\Models\UserManagement\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class SendTestSmsRequest extends FormRequest
{
    /**
     * Only platform admins send test messages.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->is_platform_admin;
    }

    protected function prepareForValidation(): void
    {
        $raw = $this->string('phone_number')->toString();
        $phone = User::normalizePhone($raw);

        $this->merge(['phone_number' => $phone === '' ? $raw : $phone]);
    }

    /**
     * The text is limited to one SMS, because every test is paid for.
     *
     * @return array<string, array<int, ValidationRule|string>>
     */
    public function rules(): array
    {
        return [
            'phone_number' => ['required', 'regex:/^255[67][0-9]{8}$/'],
            'message' => ['required', 'string', 'max:160'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['phone_number.regex' => 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.'];
    }
}
