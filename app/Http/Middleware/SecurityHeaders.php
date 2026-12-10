<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Baseline security headers. A Content-Security-Policy follows in the hardening sprint.
 */
class SecurityHeaders
{
    /** Routes whose URL contains a secret token: never leak it through the Referer header. */
    private const TOKEN_ROUTES = ['password.reset', 'invitations.show', 'property-invitations.show', 'access-invitations.show'];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set(
            'Referrer-Policy',
            $request->routeIs(...self::TOKEN_ROUTES) ? 'no-referrer' : 'strict-origin-when-cross-origin',
        );

        return $response;
    }
}
