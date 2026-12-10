<?php

namespace App\Domain\Access\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\PlanLimit;
use App\Models\Organization;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AcceptAccessGrant
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * Accept a shared property for an organization. Only the invited contact, with a verified
     * account, who is owner or admin of that organization, can accept; the link works once.
     */
    public function handle(User $user, string $plainToken, Organization $organization): PropertyAccessGrant
    {
        return DB::transaction(function () use ($user, $plainToken, $organization) {
            $grant = PropertyAccessGrant::query()
                ->where('token_hash', PropertyAccessGrant::hashToken($plainToken))
                ->lockForUpdate()
                ->first();

            if ($grant === null || ! $grant->isPendingInvitation()) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is ongeldig, verlopen of al gebruikt.']);
            }

            if (! $user->hasVerifiedEmail() || Str::lower($user->email) !== Str::lower($grant->invited_email)) {
                throw ValidationException::withMessages(['invitation' => 'Deze uitnodiging is voor een ander e-mailadres.']);
            }

            if (! $this->access->canAcceptFor($user, $organization)) {
                throw ValidationException::withMessages(['organization_id' => 'Alleen een eigenaar of beheerder van de organisatie kan dit aanvaarden.']);
            }

            $alreadyShared = PropertyAccessGrant::query()
                ->where('property_id', $grant->property_id)
                ->where('grantee_organization_id', $organization->id)
                ->whereNull('revoked_at')
                ->lockForUpdate()
                ->exists();

            if ($alreadyShared) {
                throw ValidationException::withMessages(['organization_id' => 'Deze woning is al gedeeld met deze organisatie.']);
            }

            $this->entitlements->ensureWithinLimit($organization, PlanLimit::Properties);

            $grant->grantee_organization_id = $organization->id;
            $grant->accepted_at = now();
            $grant->accepted_by_user_id = $user->id;
            $grant->save();

            $this->audit->record(AuditEvent::ACCESS_GRANT_ACCEPTED, $user, $organization, $grant, [
                'property_id' => $grant->property_id,
                'permission' => $grant->permission->value,
            ]);

            return $grant;
        });
    }
}
