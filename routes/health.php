<?php

use App\Http\Controllers\HealthController;
use App\Http\Controllers\HealthDetailsController;
use Illuminate\Support\Facades\Route;

// Registered outside the "web" group: no session, cookies or CSRF for probes.
Route::get('/health', HealthController::class)->name('health');

// Detailed checks for the external uptime monitor; bearer token required (ADR 0015).
Route::get('/health/details', HealthDetailsController::class)
    ->middleware('throttle:60,1')
    ->name('health.details');
