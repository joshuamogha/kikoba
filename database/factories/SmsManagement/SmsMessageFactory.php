<?php

namespace Database\Factories\SmsManagement;

use App\Models\SmsManagement\SmsMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SmsMessage>
 */
class SmsMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recipient' => '2557'.fake()->numerify('########'),
            'purpose' => 'phone_verification',
            'message' => 'Test message',
            'provider_message_id' => 'SMS-'.fake()->unique()->bothify('########-??????????'),
            'status' => SmsMessage::QUEUED,
        ];
    }
}
