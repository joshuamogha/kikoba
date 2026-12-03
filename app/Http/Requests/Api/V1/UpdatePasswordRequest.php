<?php

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Auth\UpdatePasswordRequest as WebUpdatePasswordRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rules\Password;

/**
 * The same rules as the website, checking the current password for the person the token belongs to.
 */
class UpdatePasswordRequest extends WebUpdatePasswordRequest
{
    /**
     * @return array<string, array<int, ValidationRule|Password|string>>
     */
    public function rules(): array
    {
        return [...parent::rules(), 'current_password' => ['required', 'string', 'current_password:sanctum']];
    }
}
