<?php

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
