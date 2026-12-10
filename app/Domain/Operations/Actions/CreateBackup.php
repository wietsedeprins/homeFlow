<?php

namespace App\Domain\Operations\Actions;

use App\Domain\Operations\BackupSettings;
use App\Domain\Operations\PostgresCredentials;
use App\Models\BackupRun;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Daily database backup (ADR 0015): pg_dump, encrypted with age for an offline key, uploaded to
 * the separate backup bucket. The unencrypted dump never touches the disk: pg_dump streams
 * straight into age. Old backups beyond the retention period are removed afterwards.
 */
class CreateBackup
{
    public function handle(): BackupRun
    {
        $run = BackupRun::start(BackupRun::BACKUP);
        $encrypted = (string) tempnam(sys_get_temp_dir(), 'homeflow-backup-');

        try {
            if (! BackupSettings::enabled()) {
                throw new RuntimeException('BACKUP_AGE_RECIPIENT is not set; backups are disabled.');
            }

            Process::timeout(3600)
                ->env([
                    ...PostgresCredentials::environment(),
                    'AGE_RECIPIENT' => BackupSettings::recipient(),
                    'BACKUP_OUT' => $encrypted,
                ])
                ->run(['bash', '-c', 'set -o pipefail; pg_dump --format=custom --no-owner --no-privileges | age --encrypt --recipient "$AGE_RECIPIENT" --output "$BACKUP_OUT"'])
                ->throw();

            $size = (int) filesize($encrypted);

            if ($size === 0) {
                throw new RuntimeException('The encrypted backup is empty.');
            }

            $file = sprintf('%s/homeflow-%s-%s.dump.age', BackupSettings::DIRECTORY, app()->environment(), now()->utc()->format('Ymd\THis\Z'));
            $stream = fopen($encrypted, 'rb');

            if ($stream === false) {
                throw new RuntimeException('The encrypted backup could not be read.');
            }

            try {
                Storage::disk(BackupSettings::DISK)->writeStream($file, $stream);
            } finally {
                fclose($stream);
            }

            $run->succeed($file, $size, ['pruned' => $this->prune($file)]);

            return $run;
        } catch (Throwable $exception) {
            $run->fail($exception);

            throw $exception;
        } finally {
            @unlink($encrypted);
        }
    }

    /**
     * Removes backups older than the retention period. Never the one just made, and never fatal:
     * when the credentials may not delete (recommended, with a lifecycle rule on the bucket
     * instead), the backup itself still counts as done.
     */
    private function prune(string $current): int
    {
        $disk = Storage::disk(BackupSettings::DISK);
        $cutoff = now()->subDays(BackupSettings::retentionDays())->getTimestamp();
        $pruned = 0;

        try {
            foreach ($disk->files(BackupSettings::DIRECTORY) as $file) {
                if ($file !== $current && str_ends_with($file, '.dump.age') && $disk->lastModified($file) < $cutoff) {
                    $disk->delete($file);
                    $pruned++;
                }
            }
        } catch (Throwable $exception) {
            Log::warning('Old backups could not be removed.', ['exception' => $exception::class]);
        }

        return $pruned;
    }
}
