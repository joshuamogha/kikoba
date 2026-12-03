<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RegisterDeviceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    /**
     * Register this phone for push notifications. A token belongs to one person at a time, so a phone that someone else signed in on
     * is handed over to the person registering it now.
     */
    public function store(RegisterDeviceRequest $request): JsonResponse
    {
        $request->user()->deviceTokens()->getRelated()->newQuery()->updateOrCreate(
            ['token' => $request->validated('token')],
            ['user_id' => $request->user()->id, 'platform' => $request->validated('platform'), 'device_name' => $request->validated('device_name'), 'last_used_at' => now()],
        );

        return response()->json(['message' => __('api.device_registered')], 201);
    }

    /**
     * Stop sending pushes to this phone, for when the person signs out of it.
     */
    public function destroy(Request $request): JsonResponse
    {
        $request->validate(['token' => ['required', 'string', 'max:512']]);

        $request->user()->deviceTokens()->where('token', $request->string('token')->toString())->delete();

        return response()->json(['message' => __('api.device_removed')]);
    }
}
