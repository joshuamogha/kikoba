<?php

namespace Database\Factories\UserManagement;

use App\Models\UserManagement\PhoneVerificationCode;
use App\Models\UserManagement\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<PhoneVerificationCode>
 */
class PhoneVerificationCodeFactory extends Factory
{
    /**
     * A valid code, 123456, for the user's current number.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone_number' => fn (array $attributes) => User::query()->find($attributes['user_id'])->phone_number,
            'code_hash' => Hash::make('123456'),
            'attempts' => 0,
            'expires_at' => now()->addMinutes(PhoneVerificationCode::LIFETIME),
        ];
    }
}
