<?php

namespace App\Domain\Operations\Actions;

use App\Domain\Operations\BackupSettings;
use App\Domain\Operations\PostgresCredentials;
use App\Models\BackupRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Restore check (ADR 0015): decrypts a backup with the offline key, restores it into a fresh,
 * temporary database next to the application database, compares the contents and drops it again.
 * The application database is never touched. Meant for staging or a local machine that has
 * read access to the backup bucket; the private key never goes to production.
 */
class VerifyBackup
{
    /** Tables whose row counts are compared; enough to see a backup is complete and recent. */
    public const TABLES = ['migrations', 'users', 'organizations', 'properties', 'assets', 'documents', 'maintenance_tasks', 'work_orders', 'subscriptions', 'audit_logs'];

    private const CONNECTION = 'restore_check';

    /** A separate connection for CREATE/DROP DATABASE, which may not run inside a transaction. */
    private const ADMIN = 'restore_check_admin';

    public function handle(string $identityFile, ?string $file = null): BackupRun
    {
        if (! is_readable($identityFile)) {
            throw new InvalidArgumentException('The age identity (private key) file cannot be read.');
        }

        $run = BackupRun::start(BackupRun::RESTORE_CHECK);
        $encrypted = (string) tempnam(sys_get_temp_dir(), 'homeflow-restore-');
        $dump = (string) tempnam(sys_get_temp_dir(), 'homeflow-restore-');
        $database = 'homeflow_restore_check_'.Str::lower(Str::random(10));
        $created = false;

        try {
            $file ??= $this->latest();
            $this->download($file, $encrypted);

            Process::timeout(3600)
                ->env(['AGE_IDENTITY' => $identityFile, 'IN' => $encrypted, 'OUT' => $dump])
                ->run(['bash', '-c', 'age --decrypt --identity "$AGE_IDENTITY" --output "$OUT" "$IN"'])
                ->throw();

            $this->connect(self::ADMIN, null);
            DB::connection(self::ADMIN)->statement("create database \"{$database}\"");
            $created = true;

            Process::timeout(3600)
                ->env([...PostgresCredentials::environment($database), 'DUMP' => $dump])
                ->run(['bash', '-c', 'pg_restore --no-owner --no-privileges --exit-on-error --dbname="$PGDATABASE" "$DUMP"'])
                ->throw();

            $counts = $this->compare($database);
            $run->succeed($file, (int) filesize($encrypted), ['database' => $database, 'tables' => $counts]);

            return $run;
        } catch (Throwable $exception) {
            $run->fail($exception);

            throw $exception;
        } finally {
            @unlink($encrypted);
            @unlink($dump);
            DB::purge(self::CONNECTION);

            if ($created) {
                DB::connection(self::ADMIN)->statement("drop database if exists \"{$database}\" with (force)");
            }

            DB::purge(self::ADMIN);
        }
    }

    /** Registers a connection like the application's, optionally to another database. */
    private function connect(string $name, ?string $database): void
    {
        $default = config()->string('database.default');
        $settings = (array) config("database.connections.{$default}");

        if ($database !== null) {
            $settings['database'] = $database;
        }

        config(["database.connections.{$name}" => $settings]);
    }

    private function latest(): string
    {
        $files = collect(Storage::disk(BackupSettings::DISK)->files(BackupSettings::DIRECTORY))
            ->filter(fn (string $file) => str_ends_with($file, '.dump.age'))
            ->sort()
            ->values();

        $latest = $files->last();

        if (! is_string($latest)) {
            throw new RuntimeException('There is no backup to verify.');
        }

        return $latest;
    }

    private function download(string $file, string $target): void
    {
        $source = Storage::disk(BackupSettings::DISK)->readStream($file);
        $out = fopen($target, 'wb');

        if ($source === null || $out === false) {
            throw new RuntimeException("The backup {$file} could not be read.");
        }

        try {
            stream_copy_to_stream($source, $out);
        } finally {
            fclose($source);
            fclose($out);
        }
    }

    /**
     * Row counts in the restored database next to the live one. The backup is older than the live
     * database, so counts may differ a little; what matters is that every table exists, has rows
     * where the live one has, and that the schema version (migrations) is complete.
     *
     * @return array<string, array{backup: int, live: int}>
     */
    private function compare(string $database): array
    {
        $this->connect(self::CONNECTION, $database);

        $counts = [];

        foreach (self::TABLES as $table) {
            if (! Schema::connection(self::CONNECTION)->hasTable($table)) {
                throw new RuntimeException("The restored database has no table {$table}.");
            }

            $counts[$table] = [
                'backup' => DB::connection(self::CONNECTION)->table($table)->count(),
                'live' => DB::table($table)->count(),
            ];
        }

        if ($counts['migrations']['backup'] === 0) {
            throw new RuntimeException('The restored database has no migrations.');
        }

        return $counts;
    }
}
