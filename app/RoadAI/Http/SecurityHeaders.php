<?php

namespace App\RoadAI\Http;

use Illuminate\Http\Request;

final class SecurityHeaders
{
    public function handle(Request $request, \Closure $next)
    {
        $response = $next($request);
        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        if (! $headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(self)');
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'");
        }
        if ($request->routeIs('staff.*', 'ra.admin', 'ra.home', 'ra.privacy', 'ra.login', 'ra.signup', 'ra.forgot', 'ra.reset', 'ra.account')) {
            $headers->set('Content-Security-Policy', $headers->get('Content-Security-Policy')."; script-src 'self'; style-src 'self' 'unsafe-inline'; frame-src 'none'; worker-src 'self'");
        }
        // External map SDKs require an integration-tested allowlist before enforcement.
        $headers->set('Content-Security-Policy-Report-Only', "default-src 'self'; script-src 'self' https://api-maps.yandex.ru https://mapgl.2gis.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; connect-src 'self' https:; worker-src 'self' blob:; frame-src 'none'");
        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
