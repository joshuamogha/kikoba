<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\UserManagement\DeleteAccount;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdatePasswordRequest;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\MeResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    /**
     * The signed in person.
     */
    public function show(Request $request): MeResource
    {
        return new MeResource($request->user());
    }

    /**
     * Change the name.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $request->user()->update($request->validated());

        return response()->json(['message' => __('api.profile_updated'), 'data' => new MeResource($request->user())]);
    }

    /**
     * Change the password and sign out of every other phone, so a lost phone cannot stay signed in.
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        $user->update(['password' => $request->string('password')->toString()]);
        $user->tokens()->whereKeyNot($user->currentAccessToken()->getKey())->delete();

        return response()->json(['message' => __('api.password_changed')]);
    }

    /**
     * Delete the signed in person's account, after they confirm their password. Their phones are signed out.
     */
    public function destroy(Request $request, DeleteAccount $deleteAccount): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'current_password:sanctum']], [
            'password.current_password' => __('messages.password.current_wrong'),
        ]);

        $user = $request->user();

        if (($reason = $deleteAccount->blockedReason($user)) !== null) {
            return response()->json(['message' => $reason], 422);
        }

        $deleteAccount->handle($user);

        return response()->json(['message' => __('messages.account_delete.done')]);
    }
}
