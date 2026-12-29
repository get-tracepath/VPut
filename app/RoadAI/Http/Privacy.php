<?php

namespace App\RoadAI\Http;

use App\RoadAI\Services\ValidationText;
use Illuminate\Http\Request;

class Privacy
{
    public function handle(Request $request, \Closure $next)
    {
        ValidationText::apply();
        // Laravel uses Referer for back() and validation redirects.
        $source = $request->headers->get('referer');
        if ($source && ! str_starts_with($source, $request->getSchemeAndHttpHost().'/')) {
            $request->headers->remove('referer');
        }
        RequestInput::check($request);
        $response = $next($request);
        if ($response->isRedirect() && $request->session()->has('errors')) {
            $request->session()->flash('failedAction', '/'.$request->path());
        }
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; frame-ancestors 'none'; form-action 'self'");
        if (! $response->headers->has('Referrer-Policy')) {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=()');
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
