<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Models\MaintenancePlan;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Maintenance follows the property (ADR 0011): whoever sees the property sees the plans; whoever
 * may edit it manages them. No access gives 404.
 */
class MaintenancePlanPolicy
{
    public function __construct(private readonly PropertyAccess $access) {}

    public function view(User $user, MaintenancePlan $plan): Response
    {
        return $this->access->canView($user, $plan->property) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Property $property): Response
    {
        if ($this->access->canEdit($user, $property)) {
            return Response::allow();
        }

        return $this->access->canView($user, $property)
            ? Response::deny('Je mag geen onderhoud plannen voor deze woning.')
            : Response::denyAsNotFound();
    }

    public function update(User $user, MaintenancePlan $plan): Response
    {
        $response = $this->create($user, $plan->property);

        if ($response->allowed() && ! $plan->is_active) {
            return Response::deny('Dit onderhoudsplan is afgelopen of stopgezet.');
        }

        return $response;
    }

    public function stop(User $user, MaintenancePlan $plan): Response
    {
        return $this->update($user, $plan);
    }
}
