<?php

namespace App\Domain\Access;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The single place that decides who may see or change a property (ADR 0003).
 *
 * Access comes from exactly three relations, all re-read from the database on every call:
 *
 * 1. a current ownership: full rights, including managing access;
 * 2. an active membership (family, resident, tenant): read only;
 * 3. an active access grant to the organization the user is currently working in, limited by
 *    both the grant's permission and the user's organization role.
 *
 * Being an organization member alone never gives access to a property (CLAUDE.md, rule 10).
 */
class PropertyAccess
{
    public function __construct(private readonly OrganizationContext $context) {}

    public function isOwner(User $user, Property $property): bool
    {
        return PropertyOwnership::query()
            ->where('property_id', $property->id)
            ->where('user_id', $user->id)
            ->current()
            ->exists();
    }

    public function isMember(User $user, Property $property): bool
    {
        return PropertyMembership::query()
            ->where('property_id', $property->id)
            ->where('user_id', $user->id)
            ->active()
            ->exists();
    }

    /** The active grant of the user's current organization on this property, if any. */
    public function organizationGrant(User $user, Property $property): ?PropertyAccessGrant
    {
        $membership = $this->context->resolve($user);

        if ($membership === null) {
            return null;
        }

        return PropertyAccessGrant::query()
            ->where('property_id', $property->id)
            ->where('grantee_organization_id', $membership->organization_id)
            ->active()
            ->first();
    }

    public function canView(User $user, Property $property): bool
    {
        return $this->isOwner($user, $property)
            || $this->isMember($user, $property)
            || $this->organizationAllows($user, $property, AccessPermission::View);
    }

    public function canEdit(User $user, Property $property): bool
    {
        return $this->isOwner($user, $property)
            || $this->organizationAllows($user, $property, AccessPermission::Edit);
    }

    /** Only owners give or revoke access, invite people and manage co-owners. */
    public function canManageAccess(User $user, Property $property): bool
    {
        return $this->isOwner($user, $property);
    }

    /**
     * Properties the user owns or is a member of (the personal "Home" view).
     *
     * @return Builder<Property>
     */
    public function personalProperties(User $user): Builder
    {
        return Property::query()->where(fn (Builder $query) => $query
            ->whereHas('ownerships', fn (Builder $q) => $q->where('user_id', $user->id)->whereNull('valid_until'))
            ->orWhereHas('memberships', fn (Builder $q) => $q->where('user_id', $user->id)->where('status', 'active'))
        );
    }

    /**
     * Properties shared with the organization, for a member whose role may see shared properties.
     * Returns nothing for other roles.
     *
     * @return Builder<Property>
     */
    public function sharedWith(OrganizationMember $membership): Builder
    {
        $query = Property::query();

        if (! $membership->isActive() || ! $membership->role->can(OrganizationPermission::ViewSharedProperties)) {
            return $query->whereRaw('false');
        }

        return $query->whereHas('accessGrants', fn (Builder $grants) => $grants
            ->where('grantee_organization_id', $membership->organization_id)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
        );
    }

    /** Whether the user may accept access grants on behalf of this organization. */
    public function canAcceptFor(User $user, Organization $organization): bool
    {
        return $user->activeMembershipIn($organization)?->role->can(OrganizationPermission::AcceptPropertyAccess) ?? false;
    }

    private function organizationAllows(User $user, Property $property, AccessPermission $needed): bool
    {
        $membership = $this->context->resolve($user);

        if ($membership === null) {
            return false;
        }

        $rolePermission = $needed === AccessPermission::Edit
            ? OrganizationPermission::EditSharedProperties
            : OrganizationPermission::ViewSharedProperties;

        if (! $membership->role->can($rolePermission)) {
            return false;
        }

        return $this->organizationGrant($user, $property)?->permission->allows($needed) ?? false;
    }
}
