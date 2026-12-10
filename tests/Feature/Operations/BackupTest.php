<?php

use App\Domain\Operations\Actions\CreateBackup;
use App\Domain\Operations\Actions\VerifyBackup;
use App\Models\BackupRun;
use Illuminate\Process\Exceptions\ProcessFailedException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('backups');
    config(['homeflow.backup.age_recipient' => 'age1testrecipientonlyforthetestsuite']);
});

/** Fakes pg_dump | age: writes some bytes where the real pipeline would write the encrypted dump. */
function fakeBackupPipeline(string $bytes = 'encrypted-dump'): void
{
    Process::fake(function (PendingProcess $process) use ($bytes) {
        file_put_contents((string) $process->environment['BACKUP_OUT'], $bytes);

        return Process::result();
    });
}

it('streams pg_dump into age and uploads only the encrypted file', function () {
    fakeBackupPipeline();

    $run = app(CreateBackup::class)->handle();

    expect($run->status)->toBe('succeeded')
        ->and($run->file)->toMatch('#^database/homeflow-testing-\d{8}T\d{6}Z\.dump\.age$#')
        ->and($run->size_bytes)->toBe(strlen('encrypted-dump'))
        ->and(Storage::disk('backups')->get((string) $run->file))->toBe('encrypted-dump');

    Process::assertRan(function (PendingProcess $process) {
        $command = implode(' ', (array) $process->command);

        // The password goes through the environment, never on the command line.
        return str_contains($command, 'set -o pipefail; pg_dump --format=custom')
            && str_contains($command, 'age --encrypt --recipient "$AGE_RECIPIENT"')
            && ! str_contains($command, (string) config('database.connections.pgsql.password'))
            && $process->environment['AGE_RECIPIENT'] === 'age1testrecipientonlyforthetestsuite'
            && array_key_exists('PGPASSWORD', $process->environment);
    });
});

it('records a failed backup and uploads nothing', function () {
    Process::fake(['*' => Process::result(errorOutput: 'pg_dump: error: connection failed', exitCode: 1)]);

    expect(fn () => app(CreateBackup::class)->handle())->toThrow(ProcessFailedException::class);

    $run = BackupRun::query()->sole();
    expect($run->status)->toBe('failed')
        ->and($run->error)->toContain('ProcessFailedException')
        ->and($run->finished_at)->not->toBeNull()
        ->and(Storage::disk('backups')->allFiles())->toBe([]);
});

it('refuses to make an unencrypted backup', function () {
    config(['homeflow.backup.age_recipient' => '']);
    Process::fake();

    expect(fn () => app(CreateBackup::class)->handle())->toThrow(RuntimeException::class, 'BACKUP_AGE_RECIPIENT');

    Process::assertNothingRan();
    expect(BackupRun::query()->sole()->status)->toBe('failed');
});

it('removes backups older than the retention period but keeps recent ones', function () {
    config(['homeflow.backup.retention_days' => 30]);
    $disk = Storage::disk('backups');
    $disk->put('database/homeflow-testing-20261001T011700Z.dump.age', 'old');
    $disk->put('database/homeflow-testing-20261201T011700Z.dump.age', 'recent');
    $disk->put('database/notes.txt', 'not a backup');
    touch($disk->path('database/homeflow-testing-20261001T011700Z.dump.age'), now()->subDays(40)->getTimestamp());
    touch($disk->path('database/notes.txt'), now()->subDays(40)->getTimestamp());
    touch($disk->path('database/homeflow-testing-20261201T011700Z.dump.age'), now()->subDays(9)->getTimestamp());
    fakeBackupPipeline();

    $run = app(CreateBackup::class)->handle();

    expect($run->details)->toBe(['pruned' => 1])
        ->and($disk->exists('database/homeflow-testing-20261001T011700Z.dump.age'))->toBeFalse()
        ->and($disk->exists('database/homeflow-testing-20261201T011700Z.dump.age'))->toBeTrue()
        ->and($disk->exists('database/notes.txt'))->toBeTrue();
});

it('runs the backup command and reports failures with a non-zero exit code', function () {
    fakeBackupPipeline();
    $this->artisan('homeflow:backup')->assertSuccessful();

    Process::fake(['*' => Process::result(exitCode: 1)]);
    $this->artisan('homeflow:backup')->assertFailed();
});

it('refuses the restore check in production, where the private key must never be', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('homeflow:backup-verify', ['--identity' => '/tmp/key.txt'])->assertExitCode(2);
});

it('restores a real backup into a temporary database and drops it again', function () {
    // End-to-end with the real tools. Runs where pg_dump/age exist and pg_dump matches the server
    // (staging, the sandbox); skipped where they do not (e.g. the local dev image).
    $server = (int) DB::scalar('show server_version_num');
    $client = Process::run(['pg_dump', '--version']);
    preg_match('/(\d+)\.\d+/', $client->output(), $version);

    if (! $client->successful() || ! Process::run(['age', '--version'])->successful() || (int) ($version[1] ?? 0) < intdiv($server, 10000)) {
        $this->markTestSkipped('pg_dump/age not available in a version matching the database server.');
    }

    $keyFile = (string) tempnam(sys_get_temp_dir(), 'age-key-');
    Process::run(['age-keygen', '-o', $keyFile.'.key'])->throw();
    rename($keyFile.'.key', $keyFile);
    preg_match('/public key: (age1[0-9a-z]+)/', (string) file_get_contents($keyFile), $public);
    config(['homeflow.backup.age_recipient' => $public[1]]);

    $backup = app(CreateBackup::class)->handle();
    $encrypted = Storage::disk('backups')->get((string) $backup->file);
    expect($encrypted)->toStartWith('age-encryption.org/v1')
        ->and($encrypted)->not->toContain('CREATE TABLE');

    $check = app(VerifyBackup::class)->handle($keyFile);
    unlink($keyFile);

    expect($check->status)->toBe('succeeded')
        ->and($check->details['tables']['migrations']['backup'])->toBe(DB::table('migrations')->count())
        ->and(DB::scalar('select count(*) from pg_database where datname = ?', [$check->details['database']]))->toBe(0);
});
