<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\UpdatesUserPasswords;

class UpdateUserPassword implements UpdatesUserPasswords
{
    use PasswordValidationRules;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Other sessions of this user are signed out by the AuthenticateSession middleware,
     * because the stored password hash no longer matches.
     *
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        $validated = Validator::make($input, [
            'current_password' => ['required', 'string', 'current_password:web'],
            'password' => $this->passwordRules(),
        ], [
            'current_password.current_password' => 'Het huidige wachtwoord is onjuist.',
        ])->validateWithBag('updatePassword');

        // The "hashed" cast on User hashes the password.
        $user->forceFill(['password' => $validated['password']])->save();

        $this->audit->record(AuditEvent::PASSWORD_CHANGED, $user, subject: $user);
    }
}
