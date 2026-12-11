<?php

use App\Domain\Operations\BackupSettings;
use App\Domain\Operations\Heartbeat;
use App\Domain\Operations\Jobs\QueueHeartbeat;
use App\Models\DemoRequest;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sprint 7 (ADR 0011): daily, idempotent. Runs in Docker via the "scheduler" service.
Schedule::command('maintenance:run')
    ->dailyAt('07:00')
    ->timezone('Europe/Brussels')
    ->withoutOverlapping()
    ->onOneServer();

// Sprint 11 (ADR 0015): heartbeats for monitoring (/health/details).
Schedule::call(fn () => Heartbeat::beat(Heartbeat::SCHEDULER))
    ->name('heartbeat:scheduler')
    ->everyMinute();

Schedule::job(new QueueHeartbeat)
    ->name('heartbeat:queue')
    ->everyFiveMinutes();

// Daily encrypted database backup, only where a backup key is configured (staging, production).
Schedule::command('homeflow:backup')
    ->dailyAt('02:17')
    ->timezone('Europe/Brussels')
    ->when(fn () => BackupSettings::enabled())
    ->withoutOverlapping(120)
    ->onOneServer();

// Deletes demo requests older than the retention period (ADR 0018).
Schedule::command('model:prune', ['--model' => [DemoRequest::class]])
    ->dailyAt('03:41')
    ->timezone('Europe/Brussels')
    ->onOneServer();
