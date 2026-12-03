<?php

namespace Database\Factories\NotificationManagement;

use App\Models\NotificationManagement\DeviceToken;
use App\Models\UserManagement\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceToken>
 */
class DeviceTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token' => fake()->unique()->sha256(),
            'platform' => fake()->randomElement(['android', 'ios']),
            'device_name' => 'Pixel 8',
        ];
    }
}
