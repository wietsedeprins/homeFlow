<?php

namespace App\Domain\Properties\Actions;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Enums\AccessScope;
use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A company registers a property for a customer (ADR 0007). The property has no owner yet; the
 * organization gets an accepted Edit grant so it can look after it and invite the real owner.
 * Once an owner accepts, the owner decides about the grant like any other.
 */
class CreateOrganizationProperty
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * @param  array<string, mixed>  $details  Validated by PropertyDetailsRequest.
     */
    public function handle(OrganizationMember $membership, array $details, ?Customer $customer): Property
    {
        if (! $membership->isActive() || ! $membership->role->can(OrganizationPermission::CreateProperties)) {
            throw new AuthorizationException('Je mag geen woningen registreren voor deze organisatie.');
        }

        if ($customer !== null && ($customer->organization_id !== $membership->organization_id || $customer->isArchived())) {
            throw new AuthorizationException('Deze klant hoort niet bij je organisatie.');
        }

        $actor = $membership->user;
        $organization = $membership->organization;

        return DB::transaction(function () use ($actor, $organization, $details, $customer) {
            $this->entitlements->ensureWithinLimit($organization, PlanLimit::Properties);

            $property = new Property($details);
            $property->created_by_user_id = $actor->id;
            $property->save();

            $grant = new PropertyAccessGrant;
            $grant->property_id = $property->id;
            $grant->grantee_organization_id = $organization->id;
            $grant->invited_email = Str::lower($actor->email);
            // No invitation is sent: the token is random and never shown, so it cannot be used.
            $grant->token_hash = PropertyAccessGrant::hashToken(Str::random(64));
            $grant->invitation_expires_at = now();
            $grant->granted_by_user_id = $actor->id;
            $grant->scope_type = AccessScope::Property;
            $grant->permission = AccessPermission::Edit;
            $grant->accepted_at = now();
            $grant->accepted_by_user_id = $actor->id;
            $grant->save();

            $this->audit->record(AuditEvent::PROPERTY_CREATED, $actor, $organization, $property, ['registered_by' => 'organization']);
            $this->audit->record(AuditEvent::ACCESS_GRANT_ACCEPTED, $actor, $organization, $grant, [
                'property_id' => $property->id,
                'permission' => AccessPermission::Edit->value,
                'reason' => 'registered_by_organization',
            ]);

            if ($customer !== null) {
                $customer->properties()->attach($property->id, ['id' => (string) Str::uuid(), 'created_by_user_id' => $actor->id]);
                $this->audit->record(AuditEvent::CUSTOMER_PROPERTY_LINKED, $actor, $organization, $customer, ['property_id' => $property->id]);
            }

            return $property;
        });
    }
}
