<?php

namespace App\Support\Push;

interface PushGateway
{
    /**
     * Send a push notification to phones.
     *
     * @param  array<int, string>  $tokens
     * @param  array<string, string>  $data  what the app needs to open the right screen
     */
    public function send(array $tokens, string $title, string $body, array $data = []): void;
}
