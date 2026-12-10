<?php

namespace App\Domain\Properties\Actions;

use App\Models\PropertyInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeclinePropertyInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * The invited person declines: only an open, unexpired invitation for their verified e-mail
     * address. The invitation is closed, so its link stops working and the owner can invite again.
     */
    public function handle(User $user, PropertyInvitation $invitation): void
    {
        DB::transaction(function () use ($user, $invitation) {
            $locked = PropertyInvitation::query()->whereKey($invitation->getKey())->lockForUpdate()->first();

            if ($locked === null || ! $locked->isPending()) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.']);
            }

            if (! $user->hasVerifiedEmail() || Str::lower($user->email) !== Str::lower($locked->email)) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is voor een ander e-mailadres.']);
            }

            $locked->revoked_at = now();
            $locked->declined_at = now();
            $locked->save();

            $this->audit->record(AuditEvent::PROPERTY_INVITATION_DECLINED, $user, null, $locked, [
                'property_id' => $locked->property_id,
                'role' => $locked->role->value,
            ]);
        });
    }
}
