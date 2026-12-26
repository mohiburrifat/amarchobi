<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $r = $next($request);
        $r->headers->set('X-Content-Type-Options', 'nosniff');
        $r->headers->set('X-Frame-Options', 'DENY');
        // Batch addresses are private, so other sites must not learn them
        $r->headers->set('Referrer-Policy', 'same-origin');
        $r->headers->set('Content-Security-Policy', "default-src 'self'; img-src 'self' blob: data:; style-src 'self' 'unsafe-inline'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'");
        if ($request->is('b/*', 'admin*')) {
            $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $r;
    }
}
