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
    private const TOKEN_ROUTES = ['password.reset', 'invitations.show', 'property-invitations.show', 'access-invitations.show', 'qr.show', 'qr.open'];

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

        // QR landing pages carry a token in the URL: keep them out of search engines and caches.
        if ($request->routeIs('qr.show', 'qr.open')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
