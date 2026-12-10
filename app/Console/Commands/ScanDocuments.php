<?php

namespace App\Console\Commands;

use App\Domain\Documents\Enums\DocumentScanStatus;
use App\Domain\Documents\Jobs\ScanDocument;
use App\Models\Document;
use Illuminate\Console\Command;

/**
 * Queues malware scans (ADR 0017): for documents that were never scanned (for example the ones
 * uploaded before the scan existed) and, with --failed, for scans that gave up earlier.
 */
class ScanDocuments extends Command
{
    protected $signature = 'homeflow:documents-scan {--failed : Ook documenten waarvan de controle eerder mislukte opnieuw controleren}';

    protected $description = 'Zet malwarecontroles in de wachtrij voor niet-gecontroleerde documenten (ADR 0017)';

    public function handle(): int
    {
        $statuses = [DocumentScanStatus::Pending];

        if ($this->option('failed') === true) {
            $statuses[] = DocumentScanStatus::Failed;
        }

        $queued = 0;

        Document::query()
            ->whereNull('purged_at')
            ->whereIn('scan_status', $statuses)
            ->select(['id', 'scan_status'])
            ->chunkById(500, function ($documents) use (&$queued) {
                foreach ($documents as $document) {
                    if ($document->scan_status === DocumentScanStatus::Failed) {
                        $document->forceFill(['scan_status' => DocumentScanStatus::Pending])->save();
                    }

                    ScanDocument::dispatch($document->id);
                    $queued++;
                }
            });

        $this->info("{$queued} document(en) in de wachtrij gezet voor een malwarecontrole.");

        return self::SUCCESS;
    }
}
