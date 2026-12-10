<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Properties\Enums\MembershipStatus;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptPropertyInvitation
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Accept with the plain token: once, before it expires, and only for a verified account
     * with the invited e-mail address. A member invited as owner becomes owner instead.
     */
    public function handle(User $user, string $plainToken): Property
    {
        return DB::transaction(function () use ($user, $plainToken) {
            $invitation = PropertyInvitation::query()
                ->where('token_hash', PropertyInvitation::hashToken($plainToken))
                ->lockForUpdate()
                ->first();

            return $this->accept($user, $invitation);
        });
    }

    /**
     * Accept from the Home dashboard, without the token: the same checks apply, so only the
     * verified account with the invited e-mail address can accept.
     */
    public function handleInvitation(User $user, PropertyInvitation $invitation): Property
    {
        return DB::transaction(fn () => $this->accept(
            $user,
            PropertyInvitation::query()->whereKey($invitation->getKey())->lockForUpdate()->first(),
        ));
    }

    /** Runs inside the caller's transaction with the invitation row locked. */
    private function accept(User $user, ?PropertyInvitation $invitation): Property
    {
        if ($invitation === null || ! $invitation->isPending()) {
            throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.']);
        }

        if (! $user->hasVerifiedEmail() || Str::lower($user->email) !== Str::lower($invitation->email)) {
            throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is voor een ander e-mailadres.']);
        }

        $propertyId = $invitation->property_id;

        $isOwner = PropertyOwnership::query()
            ->where('property_id', $propertyId)->where('user_id', $user->id)->current()
            ->lockForUpdate()->exists();

        if ($isOwner) {
            throw ValidationException::withMessages(['invitation' => 'Je bent al eigenaar van deze woning.']);
        }

        $membership = PropertyMembership::query()
            ->where('property_id', $propertyId)->where('user_id', $user->id)
            ->lockForUpdate()->first();

        if ($invitation->role->isOwner()) {
            if ($membership?->isActive()) {
                // Becoming owner replaces the narrower membership.
                $membership->status = MembershipStatus::Removed;
                $membership->removed_at = now();
                $membership->save();
            }

            $ownership = new PropertyOwnership;
            $ownership->property_id = $propertyId;
            $ownership->user_id = $user->id;
            $ownership->valid_from = now();
            $ownership->save();
        } else {
            if ($membership?->isActive()) {
                throw ValidationException::withMessages(['invitation' => 'Je hebt al toegang tot deze woning.']);
            }

            // A previously removed member is reactivated, so their history stays in one record.
            $membership ??= new PropertyMembership;
            $membership->property_id = $propertyId;
            $membership->user_id = $user->id;
            $membership->role = $invitation->role;
            $membership->status = MembershipStatus::Active;
            $membership->invited_by_user_id = $invitation->invited_by_user_id;
            $membership->accepted_at = now();
            $membership->removed_at = null;
            $membership->removed_by_user_id = null;
            $membership->save();
        }

        $invitation->accepted_at = now();
        $invitation->accepted_by_user_id = $user->id;
        $invitation->save();

        $this->audit->record(AuditEvent::PROPERTY_INVITATION_ACCEPTED, $user, null, $invitation, [
            'property_id' => $propertyId,
            'role' => $invitation->role->value,
        ]);

        return $invitation->property;
    }
}
