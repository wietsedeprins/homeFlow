<?php

namespace App\Policies;

use App\Domain\Access\PropertyAccess;
use App\Domain\Documents\DocumentAccess;
use App\Models\Document;
use App\Models\Property;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Documents follow their property, narrowed by the document's visibility (ADR 0009).
 *
 * - view/download: whoever sees the document (also on an archived property);
 * - upload, change, archive, restore: whoever may edit the property and sees the document;
 * - purge (remove the file for good): owners only, and only for an archived document.
 *
 * A document the user may not see gives 404, so its existence does not leak.
 */
class DocumentPolicy
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly DocumentAccess $documents,
    ) {}

    public function view(User $user, Document $document): Response
    {
        return $this->documents->canView($user, $document) ? Response::allow() : Response::denyAsNotFound();
    }

    /**
     * Download and preview: whoever may view it, but only once the malware scan found it clean
     * (ADR 0017). 423 Locked tells the user to try again later instead of hiding the document.
     */
    public function download(User $user, Document $document): Response
    {
        if (! $this->documents->canView($user, $document)) {
            return Response::denyAsNotFound();
        }

        return $document->isAvailable()
            ? Response::allow()
            : Response::denyWithStatus(423, 'Dit document is nog niet vrijgegeven door de malwarecontrole.');
    }

    public function create(User $user, Property $property): Response
    {
        if ($this->access->canEdit($user, $property)) {
            return Response::allow();
        }

        return $this->access->canView($user, $property)
            ? Response::deny('Je mag geen documenten toevoegen aan deze woning.')
            : Response::denyAsNotFound();
    }

    public function update(User $user, Document $document): Response
    {
        $response = $this->edit($user, $document);

        if ($response->allowed() && $document->isArchived()) {
            return Response::deny('Dit document is gearchiveerd. Herstel het eerst.');
        }

        return $response;
    }

    public function archive(User $user, Document $document): Response
    {
        return $this->update($user, $document);
    }

    public function restore(User $user, Document $document): Response
    {
        $response = $this->edit($user, $document);

        if ($response->allowed() && ! $document->isArchived()) {
            return Response::deny('Dit document is niet gearchiveerd.');
        }

        return $response;
    }

    public function purge(User $user, Document $document): Response
    {
        $response = $this->view($user, $document);

        if ($response->denied()) {
            return $response;
        }

        if (! $this->access->isOwner($user, $document->property) || $document->property->isArchived()) {
            return Response::deny('Alleen een eigenaar kan een document definitief verwijderen.');
        }

        return $document->isArchived()
            ? Response::allow()
            : Response::deny('Archiveer het document eerst.');
    }

    private function edit(User $user, Document $document): Response
    {
        $response = $this->view($user, $document);

        if ($response->denied()) {
            return $response;
        }

        return $this->access->canEdit($user, $document->property)
            ? Response::allow()
            : Response::deny('Je mag dit document niet wijzigen.');
    }
}
