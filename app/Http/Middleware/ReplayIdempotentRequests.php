<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class ReplayIdempotentRequests
{
    /**
     * A write sent with an Idempotency-Key header is carried out once. Sending it again (the phone retried after a lost answer) returns
     * the first answer instead of recording a second payment. Keys are kept for a day, per person and endpoint.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $request->isMethodSafe()) {
            return $next($request);
        }

        $cacheKey = 'idempotency:'.sha1($request->user()->id.'|'.$request->method().'|'.$request->path().'|'.$key);
        $lock = Cache::lock($cacheKey.':lock', 30);

        if (! $lock->get()) {
            return response()->json(['message' => __('api.request_in_progress')], 409);
        }

        try {
            if (($stored = Cache::get($cacheKey)) !== null) {
                return response()->json($stored['body'], $stored['status'], ['Idempotent-Replayed' => 'true']);
            }

            $response = $next($request);

            if ($response instanceof JsonResponse && $response->isSuccessful()) {
                Cache::put($cacheKey, ['body' => $response->getData(true), 'status' => $response->getStatusCode()], now()->addDay());
            }

            return $response;
        } finally {
            $lock->release();
        }
    }
}
