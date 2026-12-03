<?php

namespace App\Notifications;

use App\Models\UserManagement\User;
use App\Notifications\Channels\PushChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class MemberAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $type  a key of lang/*\/notifications.php
     * @param  array<string, string|int>  $params  what the title and text say
     * @param  array<string, string|int>  $data  what the app needs to open the right screen: the group and the record
     */
    public function __construct(public string $type, public array $params = [], public array $data = []) {}

    /**
     * The inbox always; a push as well when the person has a phone registered for it.
     *
     * @return array<int, class-string|string>
     */
    public function via(User $notifiable): array
    {
        return $notifiable->deviceTokens()->exists() ? ['database', PushChannel::class] : ['database'];
    }

    /**
     * What is kept in the inbox and sent as a push, in the language of the notification.
     *
     * @return array{type: string, title: string, body: string, data: array<string, string|int>}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'type' => $this->type,
            'title' => __("notifications.{$this->type}.title", $this->params),
            'body' => __("notifications.{$this->type}.body", $this->params),
            'data' => $this->data,
        ];
    }
}
