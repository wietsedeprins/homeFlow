<?php

namespace App\Domain\Operations;

use App\Domain\Documents\DocumentSettings;
use App\Domain\Documents\Enums\DocumentScanStatus;
use App\Domain\Documents\Scanning\MalwareScanner;
use App\Models\BackupRun;
use App\Models\Document;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Detailed health for monitoring (ADR 0015). Each check reports ok, warn or fail with a few
 * numbers; "fail" makes the endpoint answer 503 so an uptime monitor alerts. No hostnames,
 * versions, data or exception messages: failure details go to the application log.
 */
class HealthReport
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    /**
     * @return array<string, array<string, int|string|null>>
     */
    public function checks(): array
    {
        return [
            'database' => $this->probe('database', function () {
                DB::select('select 1');

                return ['status' => self::OK];
            }),
            'cache' => $this->probe('cache', function () {
                $key = 'health-check:'.Str::random(16);
                Cache::put($key, 'ok', 10);

                return ['status' => Cache::pull($key) === 'ok' ? self::OK : self::FAIL];
            }),
            'documents_storage' => $this->probe('documents_storage', function () {
                Storage::disk(DocumentSettings::disk())->exists('.health-probe');

                return ['status' => self::OK];
            }),
            'malware_scanner' => $this->probe('malware_scanner', function () {
                $waiting = Document::query()->where('scan_status', DocumentScanStatus::Pending)
                    ->where('created_at', '<', now()->subMinutes(30))->count();
                $failed = Document::query()->where('scan_status', DocumentScanStatus::Failed)->count();

                return [
                    'status' => ! app(MalwareScanner::class)->ping() ? self::FAIL : ($waiting > 0 || $failed > 0 ? self::WARN : self::OK),
                    'pending_over_30_min' => $waiting,
                    'failed' => $failed,
                ];
            }),
            'scheduler' => $this->probe('scheduler', fn () => $this->heartbeat(Heartbeat::SCHEDULER, 3)),
            'queue' => $this->probe('queue', function () {
                $beat = $this->heartbeat(Heartbeat::QUEUE, 15);
                $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();

                return [
                    ...$beat,
                    'status' => $beat['status'] === self::OK && $failed > 0 ? self::WARN : $beat['status'],
                    'pending' => Queue::size(),
                    'failed_last_24h' => $failed,
                ];
            }),
            'disk' => $this->probe('disk', function () {
                $total = disk_total_space(storage_path());
                $free = disk_free_space(storage_path());

                if ($total === false || $free === false || $total <= 0) {
                    return ['status' => self::WARN];
                }

                $percent = (int) floor($free / $total * 100);

                return [
                    'status' => $percent < config()->integer('homeflow.health.min_free_disk_percent') ? self::FAIL : self::OK,
                    'free_percent' => $percent,
                ];
            }),
            'backup' => $this->probe('backup', fn () => $this->backup()),
        ];
    }

    /**
     * @param  array<string, array<string, int|string|null>>  $checks
     */
    public static function healthy(array $checks): bool
    {
        return collect($checks)->every(fn (array $check) => $check['status'] !== self::FAIL);
    }

    /**
     * @return array{status: string, age_seconds: int|null}
     */
    private function heartbeat(string $name, int $maxMinutes): array
    {
        $last = Heartbeat::last($name);

        return [
            'status' => $last !== null && $last->greaterThan(now()->subMinutes($maxMinutes)) ? self::OK : self::FAIL,
            'age_seconds' => $last === null ? null : (int) $last->diffInSeconds(now(), true),
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function backup(): array
    {
        if (! BackupSettings::enabled()) {
            // Allowed locally; staging and production must have backups.
            return ['status' => app()->environment(['production', 'staging']) ? self::FAIL : self::WARN, 'reason' => 'disabled'];
        }

        $last = BackupRun::lastSucceeded(BackupRun::BACKUP);
        $finished = $last?->finished_at;

        return [
            'status' => $finished instanceof Carbon && $finished->greaterThan(now()->subHours(BackupSettings::maxAgeHours())) ? self::OK : self::FAIL,
            'age_hours' => $finished instanceof Carbon ? (int) $finished->diffInHours(now(), true) : null,
            'size_bytes' => $last?->size_bytes,
        ];
    }

    /**
     * @param  callable(): array<string, int|string|null>  $check
     * @return array<string, int|string|null>
     */
    private function probe(string $name, callable $check): array
    {
        try {
            return $check();
        } catch (Throwable $exception) {
            Log::warning('Health check failed.', ['check' => $name, 'exception' => $exception::class]);

            return ['status' => self::FAIL];
        }
    }
}
