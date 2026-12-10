<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Document;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Archive (set aside, file kept, can be undone) or restore a document. Authorization: DocumentPolicy.
 */
class ArchiveDocument
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    public function archive(User $actor, Document $document): void
    {
        if ($document->isArchived()) {
            return;
        }

        $document->archived_at = now();
        $document->save();

        $this->audit->record(AuditEvent::DOCUMENT_ARCHIVED, $actor, $this->access->actingOrganization($actor, $document->property), $document, ['property_id' => $document->property_id]);
    }

    public function restore(User $actor, Document $document): void
    {
        if (! $document->isArchived()) {
            return;
        }

        $document->archived_at = null;
        $document->save();

        $this->audit->record(AuditEvent::DOCUMENT_RESTORED, $actor, $this->access->actingOrganization($actor, $document->property), $document, ['property_id' => $document->property_id]);
    }
}
