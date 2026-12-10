<?php

namespace App\Domain\Documents\Actions;

use App\Domain\Access\PropertyAccess;
use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Jobs\ScanDocument;
use App\Models\Document;
use App\Models\Property;
use App\Models\User;
use App\Rules\DocumentFile;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Store an uploaded file on the private documents disk under a random key and record it
 * (ADR 0004). Validation (type, content, size) and authorization happen before this action.
 * The document starts as "pending" and is queued for a malware scan (ADR 0017).
 */
class UploadDocument
{
    public function __construct(
        private readonly PropertyAccess $access,
        private readonly AuditLogger $audit,
        private readonly Entitlements $entitlements,
    ) {}

    /**
     * @param  array<string, mixed>  $details  title, document_type, document_date, visibility (validated).
     */
    public function upload(User $actor, Property $property, UploadedFile $file, array $details, ?string $assetId, ?string $maintenanceTaskId = null, ?string $workOrderId = null): Document
    {
        $organization = $this->access->actingOrganization($actor, $property);

        // Uploads by a company count against its plan's storage (ADR 0014); owners are not limited.
        if ($organization !== null) {
            $this->entitlements->ensureWithinLimit($organization, PlanLimit::StorageBytes, (int) $file->getSize());
        }

        $disk = DocumentSettings::disk();
        $path = $file->getRealPath();
        abort_if($path === false, 422);

        // Random key, unrelated to the file name, the property or any database id.
        $key = $property->id.'/'.bin2hex(random_bytes(32));
        $stream = fopen($path, 'rb');
        abort_if($stream === false, 422);

        try {
            Storage::disk($disk)->writeStream($key, $stream);
        } finally {
            fclose($stream);
        }

        try {
            return DB::transaction(function () use ($actor, $property, $file, $details, $assetId, $maintenanceTaskId, $workOrderId, $disk, $key, $path, $organization) {
                $document = new Document($details);
                $document->property_id = $property->id;
                $document->asset_id = $assetId;
                $document->maintenance_task_id = $maintenanceTaskId;
                $document->work_order_id = $workOrderId;
                $document->disk = $disk;
                $document->storage_key = $key;
                $document->original_filename = self::safeFilename($file->getClientOriginalName());
                $document->mime_type = DocumentFile::detectedMimeType($file);
                $document->size_bytes = (int) $file->getSize();
                $document->checksum_sha256 = (string) hash_file('sha256', $path);
                $document->uploaded_by_user_id = $actor->id;
                $document->uploaded_by_organization_id = $organization?->id;
                $document->save();

                // No file name or title in the log: they can contain personal data.
                $this->audit->record(AuditEvent::DOCUMENT_UPLOADED, $actor, $organization, $document, [
                    'property_id' => $property->id,
                    'asset_id' => $assetId,
                    'maintenance_task_id' => $maintenanceTaskId,
                    'work_order_id' => $workOrderId,
                    'mime_type' => $document->mime_type,
                    'size_bytes' => $document->size_bytes,
                    'visibility' => $document->visibility->value,
                ]);

                // Blocked until the malware scan says it is clean (ADR 0017).
                ScanDocument::dispatch($document->id)->afterCommit();

                return $document;
            });
        } catch (Throwable $exception) {
            Storage::disk($disk)->delete($key);

            throw $exception;
        }
    }

    /** The name shown and used for downloads: no path, no control characters, limited length. */
    public static function safeFilename(string $name): string
    {
        $name = basename(str_replace('\\', '/', $name));
        $name = (string) preg_replace('/[\x00-\x1F\x7F"]+/u', '', $name);
        $name = trim($name, " .\t");

        if ($name === '') {
            return 'document';
        }

        if (mb_strlen($name) <= 200) {
            return $name;
        }

        $extension = pathinfo($name, PATHINFO_EXTENSION);
        $base = mb_substr(pathinfo($name, PATHINFO_FILENAME), 0, 190);

        return $extension === '' ? $base : $base.'.'.$extension;
    }
}
