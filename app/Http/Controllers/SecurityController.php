<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Fortify;

/**
 * Two-factor authentication settings (ADR 0016). Enabling, confirming, disabling and new
 * recovery codes go through Fortify's routes; this page only shows the current state.
 *
 * The secret and QR code are only sent while setup is pending. Recovery codes are only sent
 * right after they were (re)generated, never on a normal visit.
 */
class SecurityController extends Controller
{
    private const SHOW_RECOVERY_CODES_AFTER = [
        'two-factor-authentication-confirmed',
        'recovery-codes-generated',
    ];

    public function edit(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $confirmed = $user->hasConfirmedTwoFactor();
        $pending = ! $confirmed && $user->two_factor_secret !== null;
        $status = $request->session()->get('status');

        return Inertia::render('Settings/Security', [
            'twoFactor' => [
                'confirmed' => $confirmed,
                'pending' => $pending,
                'required' => $user->requiresTwoFactor(),
                'qrCode' => $pending ? 'data:image/svg+xml;base64,'.base64_encode($user->twoFactorQrCodeSvg()) : null,
                'secret' => $pending ? $this->secret($user) : null,
                'recoveryCodes' => $confirmed && in_array($status, self::SHOW_RECOVERY_CODES_AFTER, true)
                    ? $user->recoveryCodes()
                    : null,
            ],
        ]);
    }

    /** The secret for manual entry in an authenticator app (pending setup only). */
    private function secret(User $user): ?string
    {
        $secret = Fortify::currentEncrypter()->decrypt((string) $user->two_factor_secret);

        return is_string($secret) ? $secret : null;
    }
}
