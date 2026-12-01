<?php

namespace App\Support\Sms;

use Illuminate\Support\Facades\Log;

/**
 * Used while no API key is set: nothing is sent, the message is only written to the log.
 */
class LogSmsGateway implements SmsGateway
{
    public function send(string $to, string $message): SmsResult
    {
        Log::info("SMS to {$to} (not sent, no gateway key): {$message}");

        return new SmsResult(true, 'LOG-'.uniqid(), 'sent');
    }

    public function status(string $messageId): ?SmsResult
    {
        return null;
    }

    public function balance(): ?int
    {
        return null;
    }
}
