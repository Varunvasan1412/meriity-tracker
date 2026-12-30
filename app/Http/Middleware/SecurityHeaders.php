<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hardening headers on every response. Scripts, styles and images load only from this site; nothing is inline. */
class SecurityHeaders
{
    /** The one inline style allowed: the loading line that public/js/turbo.js 8.0.23 adds. A newer Turbo may need a new hash. */
    private const TURBO_STYLE = 'sha256-WAyOw4V+FqDc35lQPyRADLBWbuNK8ahvYEaQIYF1+Ps=';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $h = $response->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Referrer-Policy', 'same-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $h->set('X-Robots-Tag', 'noindex, nofollow');
        if (! $h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', "default-src 'self'; style-src 'self' '".self::TURBO_STYLE."'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
        }
        if ($request->isSecure()) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        $h->set('Cache-Control', 'no-store, private');
        $h->remove('X-Powered-By');

        return $response;
    }
}
