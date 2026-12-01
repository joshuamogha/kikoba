<?php

namespace App\Support\Sms;

interface SmsGateway
{
    /**
     * Send one message to a Tanzanian mobile number (255…).
     */
    public function send(string $to, string $message): SmsResult;

    /**
     * The current status of a message sent earlier, or null when it cannot be read.
     */
    public function status(string $messageId): ?SmsResult;

    /**
     * How many SMS are left on the account, or null when it cannot be read.
     */
    public function balance(): ?int;
}
