<?php

namespace App\RoadAI\Http;

use Illuminate\Http\Request;

class Privacy
{
    public function handle(Request $request, \Closure $next)
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'");
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=()');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
