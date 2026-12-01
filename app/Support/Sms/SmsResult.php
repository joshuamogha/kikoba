<?php

namespace App\Support\Sms;

/**
 * What the gateway answered for one message.
 */
final class SmsResult
{
    public function __construct(
        public readonly bool $accepted,
        public readonly ?string $messageId = null,
        public readonly string $status = 'failed',
        public readonly ?string $failureCode = null,
        public readonly ?string $failureReason = null,
    ) {}

    public static function failed(string $code, string $reason): self
    {
        return new self(false, null, 'failed', $code, $reason);
    }
}
