<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePhoneIsVerified
{
    /**
     * Send people whose phone number has not been confirmed with a code to the page where they enter it.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user() !== null && ! $request->user()->hasVerifiedPhone()) {
            return $request->expectsJson()
                ? response()->json(['message' => __('messages.verification.phone_required'), 'code' => 'phone_not_verified'], 403)
                : redirect()->route('phone.verification.notice');
        }

        return $next($request);
    }
}
