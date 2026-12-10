<?php

namespace App\Domain\Access;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Billing\Entitlements;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Domain\Properties\Enums\PropertyStatus;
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
 *
 * Archived properties (ADR 0007) are read only for owners and members, and invisible to
 * organizations, except for the "steward": while a property has no owner, an organization with
 * an Edit grant whose role may register properties looks after it (invites the first owner,
 * archives and restores it).
 */
class PropertyAccess
{
    public function __construct(
        private readonly OrganizationContext $context,
        private readonly Entitlements $entitlements,
    ) {}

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
        if ($this->isOwner($user, $property) || $this->isMember($user, $property)) {
            return true;
        }

        return $property->isArchived()
            ? $this->isSteward($user, $property)
            : $this->organizationAllows($user, $property, AccessPermission::View);
    }

    public function canEdit(User $user, Property $property): bool
    {
        if ($property->isArchived()) {
            return false;
        }

        return $this->isOwner($user, $property)
            || $this->organizationCanChange($user, $property);
    }

    /**
     * The user's current organization looks after a property that has no owner yet: it has an
     * Edit grant and the user's role may register properties.
     */
    public function isSteward(User $user, Property $property): bool
    {
        $membership = $this->context->resolve($user);

        if ($membership === null || ! $membership->role->can(OrganizationPermission::CreateProperties)) {
            return false;
        }

        return ! $property->hasOwner()
            && $this->organizationAllows($user, $property, AccessPermission::Edit);
    }

    /** Invite someone as owner: owners, or the steward while there is no owner. */
    public function canInviteOwner(User $user, Property $property): bool
    {
        return ! $property->isArchived()
            && ($this->isOwner($user, $property) || $this->stewardMayChange($user, $property));
    }

    public function canArchive(User $user, Property $property): bool
    {
        return ! $property->isArchived()
            && ($this->isOwner($user, $property) || $this->stewardMayChange($user, $property));
    }

    public function canRestore(User $user, Property $property): bool
    {
        return $property->isArchived()
            && ($this->isOwner($user, $property) || $this->stewardMayChange($user, $property));
    }

    /** A steward acts for its organization, so its subscription must allow changes (ADR 0014). */
    private function stewardMayChange(User $user, Property $property): bool
    {
        return $this->isSteward($user, $property) && $this->currentOrganizationAllowsChanges($user);
    }

    /** Edit through the current organization's grant, if its subscription allows changes. */
    private function organizationCanChange(User $user, Property $property): bool
    {
        return $this->organizationAllows($user, $property, AccessPermission::Edit)
            && $this->currentOrganizationAllowsChanges($user);
    }

    private function currentOrganizationAllowsChanges(User $user): bool
    {
        $organization = $this->context->resolve($user)?->organization;

        return $organization !== null && $this->entitlements->allowsChanges($organization);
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
     * Active (not archived) properties shared with the organization, for a member whose role may
     * see shared properties. Returns nothing for other roles.
     *
     * @return Builder<Property>
     */
    public function sharedWith(OrganizationMember $membership): Builder
    {
        $query = Property::query();

        if (! $membership->isActive() || ! $membership->role->can(OrganizationPermission::ViewSharedProperties)) {
            return $query->whereRaw('false');
        }

        return $query
            ->where('status', PropertyStatus::Active)
            ->whereHas('accessGrants', fn (Builder $grants) => $this->activeGrantOf($grants, $membership));
    }

    /**
     * Archived properties without an owner that the organization stewards (ADR 0007).
     *
     * @return Builder<Property>
     */
    public function archivedStewardedBy(OrganizationMember $membership): Builder
    {
        $query = Property::query();

        if (! $membership->isActive()
            || ! $membership->role->can(OrganizationPermission::CreateProperties)
            || ! $membership->role->can(OrganizationPermission::EditSharedProperties)) {
            return $query->whereRaw('false');
        }

        return $query
            ->where('status', PropertyStatus::Archived)
            ->whereDoesntHave('ownerships', fn (Builder $q) => $q->whereNull('valid_until'))
            ->whereHas('accessGrants', fn (Builder $grants) => $this->activeGrantOf($grants, $membership)
                ->where('permission', AccessPermission::Edit));
    }

    /**
     * @param  Builder<PropertyAccessGrant>  $grants
     * @return Builder<PropertyAccessGrant>
     */
    private function activeGrantOf(Builder $grants, OrganizationMember $membership): Builder
    {
        return $grants
            ->where('grantee_organization_id', $membership->organization_id)
            ->whereNotNull('accepted_at')
            ->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /**
     * The organization through which the user acts on this property: null for owners and members,
     * otherwise the current organization (for audit logs and history, never for access).
     */
    public function actingOrganization(User $user, Property $property): ?Organization
    {
        if ($this->isOwner($user, $property) || $this->isMember($user, $property)) {
            return null;
        }

        return $this->context->resolve($user)?->organization;
    }

    /**
     * The user's current organization, if it may see this property itself (active grant with a
     * role that may view, or the steward of an archived property). Used for "the company sees its
     * own uploads" (ADR 0009); owners and members get null.
     */
    public function viewingOrganization(User $user, Property $property): ?Organization
    {
        $allowed = $property->isArchived()
            ? $this->isSteward($user, $property)
            : $this->organizationAllows($user, $property, AccessPermission::View);

        return $allowed ? $this->context->resolve($user)?->organization : null;
    }

    /**
     * Whether the user's current organization (not an ownership) may edit the property: an active
     * Edit grant, a role that may edit, and the property is not archived. Work orders need this
     * even when the user also owns the property (ADR 0012).
     */
    public function organizationCanEdit(User $user, Property $property): bool
    {
        return ! $property->isArchived() && $this->organizationCanChange($user, $property);
    }

    /**
     * The active grant of an organization on a property, whatever the role of the user. Used for
     * technicians, who only reach a property through an assigned work order (ADR 0012).
     */
    public function grantOf(Organization $organization, Property $property): ?PropertyAccessGrant
    {
        if ($property->isArchived()) {
            return null;
        }

        return PropertyAccessGrant::query()
            ->where('property_id', $property->id)
            ->where('grantee_organization_id', $organization->id)
            ->active()
            ->first();
    }

    /** Whether this member may register properties for the organization (ADR 0007). */
    public function canRegisterFor(?OrganizationMember $membership): bool
    {
        return $membership !== null
            && $membership->isActive()
            && $membership->role->can(OrganizationPermission::CreateProperties)
            && $membership->role->can(OrganizationPermission::EditSharedProperties)
            && $this->entitlements->allowsChanges($membership->organization);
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
