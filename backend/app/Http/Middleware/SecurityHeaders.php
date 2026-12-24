<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** Strict-Transport-Security is set once for the whole site by the web server. */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next)
    {
        $r = $next($request);
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('X-Frame-Options', 'DENY');
        $r->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        if (! $r->headers->has('Content-Security-Policy')) {
            $r->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }

        return $r;
    }
}
