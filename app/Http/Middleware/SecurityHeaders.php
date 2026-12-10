<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers for every web response (SECURITY.md, Sprint 11).
 *
 * The Content-Security-Policy only allows scripts and styles from our own origin, plus inline
 * elements that carry this request's nonce (Inertia's progress bar and Laravel's error pages).
 * Responses that set their own policy (document previews) keep it.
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
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set(
            'Referrer-Policy',
            $request->routeIs(...self::TOKEN_ROUTES) ? 'no-referrer' : 'strict-origin-when-cross-origin',
        );
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy($nonce));
        }

        // HTTPS only, once the site is served over HTTPS (production and staging behind Caddy).
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // QR landing pages carry a token in the URL: keep them out of search engines and caches.
        if ($request->routeIs('qr.show', 'qr.open')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function contentSecurityPolicy(string $nonce): string
    {
        $script = ["'self'", "'nonce-{$nonce}'"];
        $style = ["'self'", "'nonce-{$nonce}'"];
        $connect = ["'self'"];

        // Local development with `npm run dev`: assets and hot reload come from the Vite server,
        // which injects styles without a nonce. Never the case in a production build.
        if (Vite::isRunningHot()) {
            $hot = rtrim(trim(File::get(Vite::hotFile())), '/');
            $script[] = $hot;
            $style = [...$style, $hot, "'unsafe-inline'"];
            $style = array_values(array_diff($style, ["'nonce-{$nonce}'"]));
            $connect = [...$connect, $hot, (string) preg_replace('#^http#', 'ws', $hot)];
        }

        return implode('; ', [
            "default-src 'self'",
            'script-src '.implode(' ', $script),
            'style-src '.implode(' ', $style),
            "img-src 'self' data:",
            "font-src 'self'",
            'connect-src '.implode(' ', $connect),
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}
