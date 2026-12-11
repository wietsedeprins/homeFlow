<?php

use App\Http\Controllers\Api\MarketingController;
use Illuminate\Support\Facades\Route;

// Public endpoints for the separately hosted marketing site (ADR 0018). Stateless ("api" group:
// no session, no cookies), CORS only for MARKETING_ORIGINS (config/cors.php), rate limited.
Route::prefix('public')->name('api.public.')->group(function () {
    Route::get('/plans', [MarketingController::class, 'plans'])
        ->middleware('throttle:marketing-read')
        ->name('plans');
    Route::post('/demo-requests', [MarketingController::class, 'demoRequest'])
        ->middleware('throttle:demo-requests')
        ->name('demo-requests.store');
});
