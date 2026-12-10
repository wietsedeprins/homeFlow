<?php

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// Registered outside the "web" group: no session, cookies or CSRF for probes.
Route::get('/health', HealthController::class)->name('health');
