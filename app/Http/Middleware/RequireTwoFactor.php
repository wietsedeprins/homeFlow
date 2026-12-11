<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owners and admins of an organization must set up two-factor authentication before they can
 * do anything else (ADR 0016). Checked on every request, so a promotion or a disabled second
 * factor takes effect at once. Only the routes needed to set it up (or sign out) stay open.
 */
class RequireTwoFactor
{
    /** Route names that stay reachable while two-factor authentication is missing. */
    private const ALLOWED_ROUTES = [
        'security.edit',
        'logout',
        'password.confirm',
        'password.confirm.store',
        'password.confirmation',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'verification.notice',
        'verification.verify',
        'verification.send',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || ! $user->hasVerifiedEmail()
            || $user->hasConfirmedTwoFactor()
            || $request->routeIs(...self::ALLOWED_ROUTES)
            || ! $user->requiresTwoFactor()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            abort(403, 'Two-factor authentication required.');
        }

        return redirect()->route('security.edit')
            ->with('error', 'Als eigenaar of beheerder van een organisatie moet je eerst tweestapsverificatie instellen.');
    }
}
