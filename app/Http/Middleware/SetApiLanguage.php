<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetApiLanguage
{
    /**
     * The mobile app is in Swahili only, so every API answer, validation message and SMS sent because of an API request is in Swahili.
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('sw');

        return $next($request);
    }
}
