<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Access\PropertyAccess;
use App\Models\Document;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;

/**
 * Change a document's details (not the file). Authorization: DocumentPolicy::update.
 */
class UpdateDocument
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $details  title, document_type, document_date, visibility (validated).
     */
    public function update(User $actor, Document $document, array $details, ?string $assetId): Document
    {
        $document->fill($details);
        $document->asset_id = $assetId;
        $changed = array_keys($document->getDirty());

        if ($changed !== []) {
            $document->save();
            // Field names only; the new visibility is not personal and matters for the audit.
            $this->audit->record(AuditEvent::DOCUMENT_UPDATED, $actor, $this->access->actingOrganization($actor, $document->property), $document, [
                'property_id' => $document->property_id,
                'fields' => $changed,
                'visibility' => $document->visibility->value,
            ]);
        }

        return $document;
    }
}
