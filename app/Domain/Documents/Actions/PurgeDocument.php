<?php

namespace App\Domain\Documents\Actions;

use App\Models\Document;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Remove the file for good (ADR 0009). The row stays with its metadata and purged_at, so the
 * audit trail keeps pointing at something; the document is no longer shown or served.
 * Authorization: DocumentPolicy::purge (owners only, archived documents only).
 */
class PurgeDocument
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function purge(User $actor, Document $document): void
    {
        if ($document->isPurged()) {
            return;
        }

        DB::transaction(function () use ($actor, $document) {
            $document->purged_at = now();
            $document->purged_by_user_id = $actor->id;
            $document->save();

            $this->audit->record(AuditEvent::DOCUMENT_PURGED, $actor, null, $document, [
                'property_id' => $document->property_id,
                'size_bytes' => $document->size_bytes,
            ]);
        });

        // After the commit: if deleting fails, the document is already hidden and the file can be
        // cleaned up later; a failed transaction never leaves a row pointing at a deleted file.
        Storage::disk($document->disk)->delete($document->storage_key);
    }
}
