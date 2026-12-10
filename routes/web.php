<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Organizations\AcceptInvitationController;
use App\Http\Controllers\Organizations\InvitationController;
use App\Http\Controllers\Organizations\LeaveOrganizationController;
use App\Http\Controllers\Organizations\MemberController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\SwitchOrganizationController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Authentication routes (login, register, password reset, e-mail verification, profile and
// password updates) are registered by Laravel Fortify; see config/fortify.php.

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');

    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::put('/organizations/{organization}/switch', SwitchOrganizationController::class)
        ->whereUuid('organization')
        ->name('organizations.switch');

    // Everything below works on the current organization from the session and re-checks the
    // user's membership on every request.
    Route::middleware('organization')->prefix('organization')->name('organization.')->group(function () {
        Route::get('/settings', [OrganizationController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [OrganizationController::class, 'update'])->name('settings.update');

        Route::get('/members', [MemberController::class, 'index'])->name('members.index');
        Route::patch('/members/{member}', [MemberController::class, 'update'])->whereUuid('member')->name('members.update');
        Route::delete('/members/{member}', [MemberController::class, 'destroy'])->whereUuid('member')->name('members.destroy');

        Route::post('/invitations', [InvitationController::class, 'store'])
            ->middleware('throttle:invitations')
            ->name('invitations.store');
        Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy'])
            ->whereUuid('invitation')
            ->name('invitations.destroy');

        Route::post('/leave', LeaveOrganizationController::class)->name('leave');
    });
});

// Invitation links from the e-mail. The page itself is public; accepting needs a verified account.
Route::middleware('throttle:invitation-token')->group(function () {
    Route::get('/invitations/{token}', [AcceptInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('invitations.show');
    Route::post('/invitations/{token}/accept', [AcceptInvitationController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware(['auth', 'verified'])
        ->name('invitations.accept');
});
