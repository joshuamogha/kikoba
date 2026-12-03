<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Auth\RegisterRequest as WebRegisterRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * The same account rules as the website, plus the name of the phone the token is for.
 */
class RegisterRequest extends WebRegisterRequest
{
    /**
     * @return array<string, array<int, ValidationRule|Password|string>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'device_name' => ['required', 'string', 'max:100']];
    }
}
