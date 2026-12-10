<?php

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication as FortifyDisableTwoFactorAuthentication;

/**
 * Owners and admins cannot switch off two-factor authentication (ADR 0016). Bound in place of
 * Fortify's action, so the rule holds for every route that disables it.
 */
class DisableTwoFactorAuthentication extends FortifyDisableTwoFactorAuthentication
{
    /**
     * @param  mixed  $user
     */
    public function __invoke($user): void
    {
        if ($user instanceof User && $user->requiresTwoFactor()) {
            throw ValidationException::withMessages([
                'two_factor' => 'Als eigenaar of beheerder van een organisatie kun je tweestapsverificatie niet uitschakelen.',
            ])->errorBag('disableTwoFactorAuthentication');
        }

        parent::__invoke($user);
    }
}
