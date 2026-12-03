<?php

namespace App\Notifications\Channels;

use App\Models\UserManagement\User;
use App\Notifications\MemberAlert;
use App\Support\Push\PushGateway;

class PushChannel
{
    public function __construct(private PushGateway $gateway) {}

    /**
     * Send the notification to every phone the person has registered.
     */
    public function send(User $notifiable, MemberAlert $notification): void
    {
        $tokens = $notifiable->deviceTokens()->pluck('token')->all();

        if ($tokens === []) {
            return;
        }

        ['title' => $title, 'body' => $body, 'data' => $data] = $notification->toArray($notifiable);

        $this->gateway->send($tokens, $title, $body, array_map('strval', $data));
    }
}
