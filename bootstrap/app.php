<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Explicit proxy addresses only; never trust forwarded headers from arbitrary clients.
        $proxies = array_filter(array_map('trim', explode(',', (string) env('APP_TRUSTED_PROXIES', ''))));
        if ($proxies && ! in_array('*', $proxies, true)) {
            $middleware->trustProxies(at: $proxies);
        }
        $middleware->append(\App\RoadAI\Http\SecurityHeaders::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontFlash(['otp', 'current_password', 'password', 'password_confirmation']);
    })->create();
