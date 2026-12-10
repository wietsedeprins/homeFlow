<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Models\Asset;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Installations follow their property (ADR 0008): who sees the property sees its installations,
 * who may edit the property may add and change them. No access to the property gives 404.
 */
class AssetPolicy
{
    public function __construct(private readonly PropertyAccess $access) {}

    public function view(User $user, Asset $asset): Response
    {
        return $this->access->canView($user, $asset->property) ? Response::allow() : Response::denyAsNotFound();
    }

    public function create(User $user, Property $property): Response
    {
        if ($this->access->canEdit($user, $property)) {
            return Response::allow();
        }

        return $this->access->canView($user, $property)
            ? Response::deny('Je mag geen installaties toevoegen aan deze woning.')
            : Response::denyAsNotFound();
    }

    public function update(User $user, Asset $asset): Response
    {
        $response = $this->edit($user, $asset);

        if ($response->allowed() && $asset->isArchived()) {
            return Response::deny('Deze installatie is gearchiveerd. Herstel ze eerst.');
        }

        return $response;
    }

    public function archive(User $user, Asset $asset): Response
    {
        return $this->update($user, $asset);
    }

    public function restore(User $user, Asset $asset): Response
    {
        $response = $this->edit($user, $asset);

        if ($response->allowed() && ! $asset->isArchived()) {
            return Response::deny('Deze installatie is niet gearchiveerd.');
        }

        return $response;
    }

    /** Create or renew the QR code: like changing the installation (not when archived). */
    public function issueQrCode(User $user, Asset $asset): Response
    {
        return $this->update($user, $asset);
    }

    /** See, print and revoke the QR code: whoever may edit the property, also for an archived installation. */
    public function manageQrCode(User $user, Asset $asset): Response
    {
        return $this->edit($user, $asset);
    }

    private function edit(User $user, Asset $asset): Response
    {
        if ($this->access->canEdit($user, $asset->property)) {
            return Response::allow();
        }

        return $this->view($user, $asset)->allowed()
            ? Response::deny('Je mag deze installatie niet wijzigen.')
            : Response::denyAsNotFound();
    }
}
