<?php

namespace App\Actions\Fortify;

use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function update(User $user, array $input): void
    {
        $input['email'] = is_string($input['email'] ?? null) ? Str::lower(trim($input['email'])) : null;

        $validated = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ])->validateWithBag('updateProfileInformation');

        if ($validated['email'] !== $user->email) {
            // A changed address must be verified again before it counts (e.g. for invitations).
            $user->forceFill([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'email_verified_at' => null,
            ])->save();

            $this->audit->record(AuditEvent::EMAIL_CHANGED, $user, subject: $user);
            $user->sendEmailVerificationNotification();

            return;
        }

        $user->forceFill(['name' => $validated['name']])->save();
    }
}
