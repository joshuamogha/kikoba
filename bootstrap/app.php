<?php

use App\Http\Middleware\EnsureGroupAbility;
use App\Http\Middleware\EnsureIsGroupMember;
use App\Http\Middleware\EnsurePhoneIsVerified;
use App\Http\Middleware\ReplayIdempotentRequests;
use App\Http\Middleware\SetApiLanguage;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
        $middleware->alias(['phone.verified' => EnsurePhoneIsVerified::class, 'group.member' => EnsureIsGroupMember::class, 'group.can' => EnsureGroupAbility::class, 'idempotent' => ReplayIdempotentRequests::class]);
        $middleware->api(prepend: [SetApiLanguage::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // The framework's own answers are replaced for the API with the API's wording.
        $exceptions->render(fn (AuthenticationException $exception, Request $request) => $request->is('api/*')
            ? response()->json(['message' => __('api.unauthenticated'), 'code' => 'unauthenticated'], 401)
            : null);

        $exceptions->render(function (HttpExceptionInterface $exception, Request $request) {
            $messages = [403 => 'api.forbidden', 404 => 'api.not_found', 429 => 'api.too_many_requests', 500 => 'api.server_error'];

            return $request->is('api/*') && isset($messages[$exception->getStatusCode()])
                ? response()->json(['message' => __($messages[$exception->getStatusCode()])], $exception->getStatusCode(), $exception->getHeaders())
                : null;
        });
    })->create();
