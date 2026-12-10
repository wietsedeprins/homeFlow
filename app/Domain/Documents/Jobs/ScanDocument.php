<?php

namespace App\Domain\Documents\Jobs;

use App\Domain\Documents\Enums\DocumentScanStatus;
use App\Domain\Documents\Scanning\MalwareScanner;
use App\Models\Document;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Scans one uploaded document for malware (ADR 0017). Until this job reports "clean", nobody can
 * download or preview the file. An infected file is deleted from storage right away; the record
 * stays (blocked) so the uploader sees what happened. When the scanner stays unreachable after
 * all retries the document is marked "failed" and stays blocked (fail-closed); it can be queued
 * again with `php artisan homeflow:documents-scan`.
 */
class ScanDocument implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 120;

    public function __construct(public readonly string $documentId) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 600, 1800];
    }

    public function uniqueId(): string
    {
        return $this->documentId;
    }

    public function handle(MalwareScanner $scanner, AuditLogger $audit): void
    {
        $document = Document::query()->find($this->documentId);

        // Purged in the meantime, or already decided: nothing to do (idempotent on retries).
        if ($document === null || $document->purged_at !== null || $document->scan_status === DocumentScanStatus::Clean || $document->scan_status === DocumentScanStatus::Infected) {
            return;
        }

        $stream = Storage::disk($document->disk)->readStream($document->storage_key);

        if ($stream === null) {
            throw new \RuntimeException('The document file could not be read for scanning.');
        }

        try {
            $result = $scanner->scan($stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $result->infected) {
            $document->forceFill(['scan_status' => DocumentScanStatus::Clean, 'scanned_at' => now(), 'scan_signature' => null])->save();

            return;
        }

        Storage::disk($document->disk)->delete($document->storage_key);
        $document->forceFill([
            'scan_status' => DocumentScanStatus::Infected,
            'scanned_at' => now(),
            'scan_signature' => $result->signature,
        ])->save();

        $audit->record(AuditEvent::DOCUMENT_MALWARE_DETECTED, subject: $document, metadata: [
            'property_id' => $document->property_id,
            'uploaded_by_user_id' => $document->uploaded_by_user_id,
            'uploaded_by_organization_id' => $document->uploaded_by_organization_id,
            'signature' => $result->signature,
        ]);
        Log::warning('Malware detected in an uploaded document; the file was deleted.', [
            'document_id' => $document->id,
            'signature' => $result->signature,
        ]);
    }

    public function failed(?Throwable $exception): void
    {
        $document = Document::query()->find($this->documentId);

        if ($document === null || $document->scan_status !== DocumentScanStatus::Pending) {
            return;
        }

        $document->forceFill(['scan_status' => DocumentScanStatus::Failed])->save();
        app(AuditLogger::class)->record(AuditEvent::DOCUMENT_SCAN_FAILED, subject: $document, metadata: [
            'property_id' => $document->property_id,
        ]);
        Log::error('Malware scan failed; the document stays blocked.', [
            'document_id' => $document->id,
            'exception' => $exception === null ? null : $exception::class,
        ]);
    }
}
