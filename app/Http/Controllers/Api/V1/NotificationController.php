<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\NotificationResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The person's inbox. Every query starts from their own notifications.
 */
class NotificationController extends Controller
{
    /**
     * Newest first; pass unread=1 for the ones not read yet. The number of unread ones is always included, for the badge.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        return NotificationResource::collection(
            $user->notifications()->when($request->boolean('unread'), fn ($query) => $query->whereNull('read_at'))->paginate(20)->withQueryString()
        )->additional(['unread_count' => $user->unreadNotifications()->count()]);
    }

    public function read(Request $request, string $notification): NotificationResource
    {
        $entry = $request->user()->notifications()->findOrFail($notification);

        $entry->markAsRead();

        return new NotificationResource($entry);
    }

    public function readAll(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return response()->json(['unread_count' => 0]);
    }
}
