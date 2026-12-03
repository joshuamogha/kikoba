<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

/**
 * @mixin DatabaseNotification
 */
class NotificationResource extends JsonResource
{
    /**
     * One entry of the person's inbox. `target` says which screen it belongs to: the group and the record.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->data['type'],
            'title' => $this->data['title'],
            'body' => $this->data['body'],
            // Not called `data`: a resource with that key would not be wrapped in `data` itself.
            'target' => $this->data['data'] ?? (object) [],
            'read' => $this->read_at !== null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
