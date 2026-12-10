<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Anyone without any access to a property gets 404, so property IDs reveal nothing.
 */
class PropertyPolicy
{
    public function __construct(private readonly PropertyAccess $access) {}

    public function view(User $user, Property $property): Response
    {
        return $this->access->canView($user, $property) ? Response::allow() : Response::denyAsNotFound();
    }

    public function update(User $user, Property $property): Response
    {
        if ($this->access->canEdit($user, $property)) {
            return Response::allow();
        }

        return $this->view($user, $property)->allowed()
            ? Response::deny('Je mag deze woning niet wijzigen.')
            : Response::denyAsNotFound();
    }

    public function manageAccess(User $user, Property $property): Response
    {
        if ($this->access->canManageAccess($user, $property)) {
            return Response::allow();
        }

        return $this->view($user, $property)->allowed()
            ? Response::deny('Alleen een eigenaar kan de toegang tot deze woning beheren.')
            : Response::denyAsNotFound();
    }

    public function inviteOwner(User $user, Property $property): Response
    {
        return $this->allowOr403($user, $property, $this->access->canInviteOwner($user, $property), 'Je mag geen eigenaar uitnodigen voor deze woning.');
    }

    public function archive(User $user, Property $property): Response
    {
        return $this->allowOr403($user, $property, $this->access->canArchive($user, $property), 'Je mag deze woning niet archiveren.');
    }

    public function restore(User $user, Property $property): Response
    {
        return $this->allowOr403($user, $property, $this->access->canRestore($user, $property), 'Je mag deze woning niet herstellen.');
    }

    private function allowOr403(User $user, Property $property, bool $allowed, string $message): Response
    {
        if ($allowed) {
            return Response::allow();
        }

        return $this->view($user, $property)->allowed() ? Response::deny($message) : Response::denyAsNotFound();
    }
}
