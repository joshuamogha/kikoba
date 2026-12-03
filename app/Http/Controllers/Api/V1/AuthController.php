<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\UserManagement\ConfirmPhoneVerificationCode;
use App\Actions\UserManagement\SendPhoneVerificationCode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Requests\Api\V1\VerifyPhoneRequest;
use App\Http\Resources\Api\V1\MeResource;
use App\Models\UserManagement\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Create the account, text a code to the phone number and give the phone its token. The token can only verify the phone
     * until the code is confirmed.
     */
    public function register(RegisterRequest $request, SendPhoneVerificationCode $sendCode): JsonResponse
    {
        $user = new User($request->safe()->except('device_name'));
        $user->forceFill(['is_active' => true, 'status' => 'active'])->save();

        event(new Registered($user));

        try {
            $sendCode->handle($user);
        } catch (ValidationException) {
            // The account exists; the app can ask for the code again.
        }

        return $this->tokenResponse($user, $request->string('device_name')->toString(), 201);
    }

    /**
     * Sign in with a phone number or an email address and give the phone its token.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $user = $request->authenticate();

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->tokenResponse($user, $request->string('device_name')->toString());
    }

    /**
     * Sign out of this phone only.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => __('api.logged_out')]);
    }

    /**
     * Check the code that was texted.
     */
    public function verifyPhone(VerifyPhoneRequest $request, ConfirmPhoneVerificationCode $confirm): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedPhone()) {
            return response()->json(['message' => __('api.phone_already_verified'), 'data' => new MeResource($user)]);
        }

        $confirm->handle($user, $request->string('code')->toString());

        return response()->json(['message' => __('api.phone_verified'), 'data' => new MeResource($user->refresh())]);
    }

    /**
     * Send a new code to the number on the account.
     */
    public function resendCode(Request $request, SendPhoneVerificationCode $send): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedPhone()) {
            return response()->json(['message' => __('api.phone_already_verified')]);
        }

        $send->handle($user);

        return response()->json(['message' => __('api.code_sent', ['phone' => $user->phone_number])]);
    }

    /**
     * Queue a password reset link for a verified email address. The answer is the same whether or not an account matched.
     */
    public function forgotPassword(ForgotPasswordRequest $request): JsonResponse
    {
        $user = User::findByLogin($request->string('login')->toString());

        if ($user?->email !== null && $user->hasVerifiedEmail()) {
            $status = Password::sendResetLink(['email' => $user->email]);

            if ($status === Password::RESET_THROTTLED) {
                throw ValidationException::withMessages(['login' => __('api.too_many_requests')]);
            }
        }

        return response()->json(['message' => __('api.forgot_password')]);
    }

    private function tokenResponse(User $user, string $deviceName, int $status = 200): JsonResponse
    {
        return response()->json([
            'data' => [
                'token' => $user->createToken($deviceName)->plainTextToken,
                'user' => new MeResource($user),
            ],
        ], $status);
    }
}
