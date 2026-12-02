<?php

namespace App\Http\Requests\Auth;

use App\Models\UserManagement\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class RegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normalise the phone number and email before validation.
     */
    protected function prepareForValidation(): void
    {
        $email = Str::lower(trim($this->string('email')->toString()));

        $raw = $this->string('phone_number')->toString();
        $phone = User::normalizePhone($raw);

        $this->merge([
            // Text with no digits is kept as typed, so the person is told the number is not valid rather than missing.
            'phone_number' => $phone === '' ? $raw : $phone,
            'email' => $email === '' ? null : $email,
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<int, ValidationRule|Password|string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Any way of writing the same Tanzanian mobile number is stored as 255712345678.
            'phone_number' => ['required', 'regex:/^255[67][0-9]{8}$/', 'unique:users,phone_number'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * Get the custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone_number.regex' => 'Enter a valid Tanzanian mobile number, for example 0712345678 or +255712345678.',
        ];
    }
}
