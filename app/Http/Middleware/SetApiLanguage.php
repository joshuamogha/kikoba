<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetApiLanguage
{
    /**
     * The mobile API speaks English only, so every answer, validation message and SMS sent because of an API request is in English, whatever the
     * website is set to.
     */
    public function handle(Request $request, Closure $next): Response
    {
        app()->setLocale('en');

        return $next($request);
    }
}
