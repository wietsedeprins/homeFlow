<?php

namespace App\Policies;

use App\Domain\Billing\Entitlements;
use App\Domain\Organizations\Enums\OrganizationPermission;
use App\Domain\Organizations\OrganizationContext;
use App\Models\Customer;
use App\Models\OrganizationMember;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Customers belong to one organization. Only active members of that organization, working in
 * it as their current organization, see them; anyone else gets 404 (tenant isolation).
 */
class CustomerPolicy
{
    public function __construct(
        private readonly OrganizationContext $context,
        private readonly Entitlements $entitlements,
    ) {}

    public function viewAny(User $user): Response
    {
        return $this->role($user, OrganizationPermission::ViewCustomers)
            ? Response::allow()
            : Response::deny('Je hebt geen toegang tot de klanten van deze organisatie.');
    }

    public function create(User $user): Response
    {
        if (! $this->role($user, OrganizationPermission::ManageCustomers)) {
            return Response::deny('Je mag geen klanten beheren.');
        }

        $organization = $this->context->resolve($user)?->organization;

        return $organization !== null && $this->entitlements->allowsChanges($organization)
            ? Response::allow()
            : Response::deny(Entitlements::READ_ONLY_MESSAGE);
    }

    public function view(User $user, Customer $customer): Response
    {
        if (! $this->sameOrganization($user, $customer)) {
            return Response::denyAsNotFound();
        }

        return $this->viewAny($user);
    }

    /** Change details and linked properties: active customers only. */
    public function update(User $user, Customer $customer): Response
    {
        if (! $this->sameOrganization($user, $customer)) {
            return Response::denyAsNotFound();
        }

        if (! $this->role($user, OrganizationPermission::ViewCustomers)) {
            return Response::denyAsNotFound();
        }

        if ($customer->isArchived()) {
            return Response::deny('Deze klant is gearchiveerd. Herstel de klant eerst.');
        }

        return $this->create($user);
    }

    public function archive(User $user, Customer $customer): Response
    {
        return $this->update($user, $customer);
    }

    public function restore(User $user, Customer $customer): Response
    {
        if (! $this->sameOrganization($user, $customer) || ! $this->role($user, OrganizationPermission::ViewCustomers)) {
            return Response::denyAsNotFound();
        }

        if (! $customer->isArchived()) {
            return Response::deny('Deze klant is niet gearchiveerd.');
        }

        return $this->create($user);
    }

    private function membership(User $user): ?OrganizationMember
    {
        return $this->context->resolve($user);
    }

    private function sameOrganization(User $user, Customer $customer): bool
    {
        return $this->membership($user)?->organization_id === $customer->organization_id;
    }

    private function role(User $user, OrganizationPermission $permission): bool
    {
        return $this->membership($user)?->role->can($permission) ?? false;
    }
}
