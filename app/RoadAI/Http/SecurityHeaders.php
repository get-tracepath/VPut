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
        $headers->set('Permissions-Policy', 'camera=(), payment=(), usb=(), microphone='
            .($request->routeIs('ra.ai') ? '(self)' : '()').', geolocation='
            .($request->routeIs('ra.plan', 'ra.ai') ? '(self)' : '()'));
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $headers->set('Cross-Origin-Resource-Policy', 'same-origin');
        $headers->set('X-Permitted-Cross-Domain-Policies', 'none');
        if ($response->getStatusCode() >= 400 || $request->routeIs('ra.*', 'staff.*')) {
            $headers->set('Cache-Control', 'private, no-store');
        }
        if ($request->routeIs('ra.shared', 'ra.reset', 'ra.confirm', 'staff.*')) {
            $headers->set('Referrer-Policy', 'no-referrer');
        }
        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'");
        }
        if (! $request->routeIs('ra.plan')) {
            $connections = "'self'";
            if ($request->routeIs('ra.home')) {
                $router = parse_url((string) config('roadai.osrm'));
                if (isset($router['host']) && in_array($router['scheme'] ?? '', ['https', 'http'], true)
                    && filter_var($router['host'], FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
                    $connections .= ' '.$router['scheme'].'://'.$router['host'].(isset($router['port']) ? ':'.$router['port'] : '');
                }
            }
            $headers->set('Content-Security-Policy', $headers->get('Content-Security-Policy')."; default-src 'self'; script-src 'self'; connect-src $connections; img-src 'self' https: data: blob:; font-src 'self' data:; style-src 'self' 'unsafe-inline'; frame-src 'none'; worker-src 'self'");
        }
        // External map SDKs require an integration-tested allowlist before enforcement.
        $headers->set('Content-Security-Policy-Report-Only', "default-src 'self'; script-src 'self' https://api-maps.yandex.ru https://mapgl.2gis.com; style-src 'self' 'unsafe-inline'; img-src 'self' data: https:; connect-src 'self' https:; worker-src 'self' blob:; frame-src 'none'");
        if (app()->isProduction() && $request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
