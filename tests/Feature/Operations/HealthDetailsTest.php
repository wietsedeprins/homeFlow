<?php

use App\Domain\Operations\Heartbeat;
use App\Domain\Operations\Jobs\QueueHeartbeat;
use App\Models\BackupRun;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    Storage::fake('documents');
    config([
        'homeflow.health.token' => 'test-health-token-0123456789',
        'homeflow.backup.age_recipient' => 'age1testrecipient',
        // Independent of the free space on the machine running the tests.
        'homeflow.health.min_free_disk_percent' => 0,
    ]);
});

function healthyState(): void
{
    Heartbeat::beat(Heartbeat::SCHEDULER);
    Heartbeat::beat(Heartbeat::QUEUE);
    $run = BackupRun::start(BackupRun::BACKUP);
    $run->succeed('database/homeflow-testing-x.dump.age', 1234);
}

it('does not exist without a configured token, or with a wrong one', function () {
    config(['homeflow.health.token' => '']);
    $this->getJson('/health/details')->assertNotFound();
    $this->getJson('/health/details', ['Authorization' => 'Bearer '])->assertNotFound();

    config(['homeflow.health.token' => 'test-health-token-0123456789']);
    $this->getJson('/health/details')->assertNotFound();
    $this->getJson('/health/details', ['Authorization' => 'Bearer wrong'])->assertNotFound();
    $this->getJson('/health/details?token=test-health-token-0123456789')->assertNotFound();
});

it('reports every check as ok when the platform is healthy', function () {
    healthyState();

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('status', 'ok')
        ->assertJsonPath('checks.database.status', 'ok')
        ->assertJsonPath('checks.cache.status', 'ok')
        ->assertJsonPath('checks.documents_storage.status', 'ok')
        ->assertJsonPath('checks.scheduler.status', 'ok')
        ->assertJsonPath('checks.queue.status', 'ok')
        ->assertJsonPath('checks.queue.failed_last_24h', 0)
        ->assertJsonPath('checks.backup.status', 'ok')
        ->assertJsonPath('checks.backup.size_bytes', 1234);
});

it('fails when the scheduler or the queue worker stops', function () {
    healthyState();
    $this->travel(10)->minutes();
    Heartbeat::beat(Heartbeat::QUEUE);

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertStatus(503)
        ->assertJsonPath('status', 'fail')
        ->assertJsonPath('checks.scheduler.status', 'fail')
        ->assertJsonPath('checks.queue.status', 'ok');

    $this->travel(20)->minutes();
    Heartbeat::beat(Heartbeat::SCHEDULER);

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertStatus(503)
        ->assertJsonPath('checks.queue.status', 'fail');
});

it('fails when the last backup is too old or failed, and in production when backups are off', function () {
    healthyState();
    $this->travel(27)->hours();
    Heartbeat::beat(Heartbeat::SCHEDULER);
    Heartbeat::beat(Heartbeat::QUEUE);
    BackupRun::start(BackupRun::BACKUP)->fail(new RuntimeException('upload failed'));

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertStatus(503)
        ->assertJsonPath('checks.backup.status', 'fail')
        ->assertJsonPath('checks.backup.age_hours', 27);

    config(['homeflow.backup.age_recipient' => '']);
    app()->detectEnvironment(fn () => 'production');

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertStatus(503)
        ->assertJsonPath('checks.backup.reason', 'disabled');
});

it('fails when the server is running out of disk space', function () {
    healthyState();
    config(['homeflow.health.min_free_disk_percent' => 101]);

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertStatus(503)
        ->assertJsonPath('checks.disk.status', 'fail');
});

it('warns about failed jobs without failing', function () {
    healthyState();
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'redis',
        'queue' => 'default',
        'payload' => '{}',
        'exception' => 'x',
        'failed_at' => now(),
    ]);

    $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])
        ->assertOk()
        ->assertJsonPath('checks.queue.status', 'warn')
        ->assertJsonPath('checks.queue.failed_last_24h', 1);
});

it('exposes no hostnames, versions or secrets', function () {
    healthyState();

    $body = $this->getJson('/health/details', ['Authorization' => 'Bearer test-health-token-0123456789'])->getContent();

    expect($body)->not->toContain((string) config('database.connections.pgsql.host'))
        ->not->toContain('age1testrecipient')
        ->not->toContain('test-health-token')
        ->not->toContain(PHP_VERSION);
});

it('beats from the scheduler and the queue job', function () {
    expect(Heartbeat::last(Heartbeat::QUEUE))->toBeNull();

    (new QueueHeartbeat)->handle();
    $this->artisan('schedule:run')->assertSuccessful();

    expect(Heartbeat::last(Heartbeat::QUEUE))->not->toBeNull()
        ->and(Heartbeat::last(Heartbeat::SCHEDULER))->not->toBeNull();
});
