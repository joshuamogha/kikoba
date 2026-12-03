<?php

namespace App\Support\Push;

use Illuminate\Support\Facades\Log;

/**
 * Used until a Firebase project is connected: nothing is sent, the push is only written to the log.
 */
class LogPushGateway implements PushGateway
{
    public function send(array $tokens, string $title, string $body, array $data = []): void
    {
        Log::info('Push to '.count($tokens)." phone(s) (not sent, no push service): {$title} - {$body}");
    }
}
