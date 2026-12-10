<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Properties\Enums\PropertyRole;
use App\Domain\Properties\Notifications\PropertyInvitationNotification;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class InvitePropertyPerson
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Invite a person as co-owner or member. An earlier open invitation for the same address
     * is revoked, so only the newest link works.
     */
    public function handle(User $actor, Property $property, string $email, PropertyRole $role): PropertyInvitation
    {
        $allowed = $role->isOwner()
            ? $this->access->canInviteOwner($actor, $property)
            : $this->access->canManageAccess($actor, $property) && ! $property->isArchived();

        if (! $allowed) {
            throw new AuthorizationException('Je mag voor deze woning niemand met deze rol uitnodigen.');
        }

        $email = Str::lower(trim($email));

        $alreadyOwner = $property->currentOwnerships()
            ->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [$email]))
            ->exists();
        $alreadyMember = $property->memberships()->active()
            ->whereHas('user', fn ($query) => $query->whereRaw('lower(email) = ?', [$email]))
            ->exists();

        if ($alreadyOwner || ($alreadyMember && ! $role->isOwner())) {
            throw ValidationException::withMessages(['email' => 'Deze persoon heeft al toegang tot deze woning.']);
        }

        $plainToken = Str::random(64);

        $invitation = DB::transaction(function () use ($actor, $property, $email, $role, $plainToken) {
            $previous = PropertyInvitation::query()
                ->where('property_id', $property->id)
                ->whereRaw('lower(email) = ?', [$email])
                ->open()
                ->lockForUpdate()
                ->get();

            foreach ($previous as $old) {
                $old->revoked_at = now();
                $old->save();
                $this->audit->record(AuditEvent::PROPERTY_INVITATION_REVOKED, $actor, null, $old, ['reason' => 'superseded']);
            }

            $invitation = new PropertyInvitation;
            $invitation->property_id = $property->id;
            $invitation->email = $email;
            $invitation->role = $role;
            $invitation->token_hash = PropertyInvitation::hashToken($plainToken);
            $invitation->invited_by_user_id = $actor->id;
            $invitation->expires_at = now()->addHours(config()->integer('homeflow.invitations.expire_hours'));
            $invitation->save();

            $this->audit->record(AuditEvent::PROPERTY_INVITATION_CREATED, $actor, null, $invitation, [
                'property_id' => $property->id,
                'role' => $role->value,
            ]);

            return $invitation;
        });

        Notification::route('mail', $email)
            ->notify(new PropertyInvitationNotification($invitation, $plainToken));

        return $invitation;
    }
}
