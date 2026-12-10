<?php

use App\Http\Controllers\Assets\AssetController;
use App\Http\Controllers\Billing\BillingController;
use App\Http\Controllers\Billing\FakeCheckoutController;
use App\Http\Controllers\Billing\MollieWebhookController;
use App\Http\Controllers\Customers\CustomerController;
use App\Http\Controllers\Customers\CustomerPropertyController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\Home\HomeInvitationController;
use App\Http\Controllers\Maintenance\MaintenanceController;
use App\Http\Controllers\Organizations\AcceptInvitationController;
use App\Http\Controllers\Organizations\InvitationController;
use App\Http\Controllers\Organizations\LeaveOrganizationController;
use App\Http\Controllers\Organizations\MemberController;
use App\Http\Controllers\Organizations\OrganizationController;
use App\Http\Controllers\Organizations\SwitchOrganizationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Properties\AcceptAccessGrantController;
use App\Http\Controllers\Properties\AcceptPropertyInvitationController;
use App\Http\Controllers\Properties\AccessGrantController;
use App\Http\Controllers\Properties\PropertyController;
use App\Http\Controllers\Properties\PropertyPeopleController;
use App\Http\Controllers\QrCodes\AssetQrCodeController;
use App\Http\Controllers\QrCodes\QrScanController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\WorkOrders\WorkOrderController;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Authentication routes (login, register, password reset, e-mail verification, profile and
// password updates) are registered by Laravel Fortify; see config/fortify.php.

Route::get('/', fn () => Inertia::render('Welcome'))->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    // Two-factor authentication (ADR 0016). The page asks for the password first, so the
    // secret and recovery codes are only shown after a recent password confirmation.
    Route::get('/settings/security', [SecurityController::class, 'edit'])
        ->middleware('password.confirm')
        ->name('security.edit');

    // Home dashboard: property invitations for the signed-in user's own verified e-mail address.
    Route::post('/my-invitations/{invitation}/accept', [HomeInvitationController::class, 'accept'])
        ->whereUuid('invitation')
        ->middleware('throttle:invitations')
        ->name('my-invitations.accept');
    Route::post('/my-invitations/{invitation}/decline', [HomeInvitationController::class, 'decline'])
        ->whereUuid('invitation')
        ->middleware('throttle:invitations')
        ->name('my-invitations.decline');

    Route::get('/organizations/create', [OrganizationController::class, 'create'])->name('organizations.create');
    Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
    Route::put('/organizations/{organization}/switch', SwitchOrganizationController::class)
        ->whereUuid('organization')
        ->name('organizations.switch');

    // Properties. Access is decided per property by PropertyPolicy (owners, members and
    // organizations with an active grant); child records use scoped bindings (404 otherwise).
    Route::get('/properties', [PropertyController::class, 'index'])->name('properties.index');
    Route::get('/properties/create', [PropertyController::class, 'create'])->name('properties.create');
    Route::post('/properties', [PropertyController::class, 'store'])->name('properties.store');

    Route::prefix('/properties/{property}')->whereUuid('property')->name('properties.')->scopeBindings()->group(function () {
        Route::get('/', [PropertyController::class, 'show'])->name('show');
        Route::put('/', [PropertyController::class, 'update'])->name('update');
        Route::post('/archive', [PropertyController::class, 'archive'])->name('archive');
        Route::post('/restore', [PropertyController::class, 'restore'])->name('restore');
        Route::post('/leave', [PropertyPeopleController::class, 'leave'])->name('leave');

        Route::post('/invitations', [PropertyPeopleController::class, 'invite'])
            ->middleware('throttle:invitations')
            ->name('invitations.store');
        Route::delete('/invitations/{invitation}', [PropertyPeopleController::class, 'revokeInvitation'])
            ->whereUuid('invitation')
            ->name('invitations.destroy');
        Route::delete('/owners/{ownership}', [PropertyPeopleController::class, 'removeOwner'])
            ->whereUuid('ownership')
            ->name('owners.destroy');
        Route::delete('/members/{membership}', [PropertyPeopleController::class, 'removeMember'])
            ->whereUuid('membership')
            ->name('members.destroy');

        Route::get('/assets/create', [AssetController::class, 'create'])->name('assets.create');
        Route::post('/assets', [AssetController::class, 'store'])->name('assets.store');
        Route::prefix('/assets/{asset}')->whereUuid('asset')->name('assets.')->group(function () {
            Route::get('/', [AssetController::class, 'show'])->name('show');
            Route::get('/edit', [AssetController::class, 'edit'])->name('edit');
            Route::put('/', [AssetController::class, 'update'])->name('update');
            Route::post('/archive', [AssetController::class, 'archive'])->name('archive');
            Route::post('/restore', [AssetController::class, 'restore'])->name('restore');

            // QR code (ADR 0010): only for whoever may edit the property.
            Route::post('/qr-code', [AssetQrCodeController::class, 'store'])->name('qr-code.store');
            Route::delete('/qr-code', [AssetQrCodeController::class, 'destroy'])->name('qr-code.destroy');
            Route::get('/qr-code.svg', [AssetQrCodeController::class, 'svg'])->name('qr-code.svg');
            Route::get('/qr-code/print', [AssetQrCodeController::class, 'print'])->name('qr-code.print');
        });

        // Documents (ADR 0009): files are streamed after a policy check, never served from storage.
        Route::get('/documents/create', [DocumentController::class, 'create'])->name('documents.create');
        Route::post('/documents', [DocumentController::class, 'store'])
            ->middleware('throttle:document-uploads')
            ->name('documents.store');
        Route::prefix('/documents/{document}')->whereUuid('document')->name('documents.')->group(function () {
            Route::get('/', [DocumentController::class, 'show'])->name('show');
            Route::get('/edit', [DocumentController::class, 'edit'])->name('edit');
            Route::put('/', [DocumentController::class, 'update'])->name('update');
            Route::get('/download', [DocumentController::class, 'download'])
                ->middleware('throttle:document-downloads')
                ->name('download');
            Route::get('/preview', [DocumentController::class, 'preview'])
                ->middleware('throttle:document-downloads')
                ->name('preview');
            Route::post('/archive', [DocumentController::class, 'archive'])->name('archive');
            Route::post('/restore', [DocumentController::class, 'restore'])->name('restore');
            Route::delete('/', [DocumentController::class, 'purge'])->name('purge');
        });

        // Maintenance (ADR 0011).
        Route::get('/maintenance-plans/create', [MaintenanceController::class, 'create'])->name('maintenance-plans.create');
        Route::post('/maintenance-plans', [MaintenanceController::class, 'store'])->name('maintenance-plans.store');
        Route::prefix('/maintenance-plans/{maintenancePlan}')->whereUuid('maintenancePlan')->name('maintenance-plans.')->group(function () {
            Route::get('/', [MaintenanceController::class, 'show'])->name('show');
            Route::get('/edit', [MaintenanceController::class, 'edit'])->name('edit');
            Route::put('/', [MaintenanceController::class, 'update'])->name('update');
            Route::post('/stop', [MaintenanceController::class, 'stop'])->name('stop');
        });
        Route::prefix('/maintenance-tasks/{maintenanceTask}')->whereUuid('maintenanceTask')->name('maintenance-tasks.')->group(function () {
            Route::get('/', [MaintenanceController::class, 'task'])->name('show');
            Route::post('/complete', [MaintenanceController::class, 'complete'])->name('complete');
            Route::post('/cancel', [MaintenanceController::class, 'cancel'])->name('cancel');
        });

        // New work order for the current organization (ADR 0012); the work order itself lives below.
        Route::get('/work-orders/create', [WorkOrderController::class, 'create'])->name('work-orders.create');
        Route::post('/work-orders', [WorkOrderController::class, 'store'])->name('work-orders.store');

        Route::post('/access-grants', [AccessGrantController::class, 'store'])
            ->middleware('throttle:invitations')
            ->name('access-grants.store');
        Route::delete('/access-grants/{accessGrant}', [AccessGrantController::class, 'destroy'])
            ->whereUuid('accessGrant')
            ->name('access-grants.destroy');
    });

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

        // Subscription (ADR 0014): owners and admins only, checked in the controller.
        Route::get('/billing', [BillingController::class, 'show'])->name('billing.show');
        Route::post('/billing/checkout', [BillingController::class, 'checkout'])
            ->middleware('throttle:billing')
            ->name('billing.checkout');
        Route::post('/billing/plan', [BillingController::class, 'changePlan'])
            ->middleware('throttle:billing')
            ->name('billing.plan');
        Route::post('/billing/cancel', [BillingController::class, 'cancel'])->name('billing.cancel');
        Route::get('/billing/return/{payment}', [BillingController::class, 'returned'])
            ->whereUuid('payment')
            ->name('billing.return');
        Route::get('/billing/export', [BillingController::class, 'export'])
            ->middleware('throttle:billing')
            ->name('billing.export');
    });

    // Work orders (ADR 0012). Not nested under a property: technicians see their assigned work,
    // never the property. WorkOrderPolicy decides per work order; owners and members only read.
    Route::get('/work-orders', [WorkOrderController::class, 'index'])->middleware('organization')->name('work-orders.index');
    Route::prefix('/work-orders/{workOrder}')->whereUuid('workOrder')->name('work-orders.')->group(function () {
        Route::get('/', [WorkOrderController::class, 'show'])->name('show');
        Route::get('/edit', [WorkOrderController::class, 'edit'])->name('edit');
        Route::put('/', [WorkOrderController::class, 'update'])->name('update');
        Route::post('/assign', [WorkOrderController::class, 'assign'])->name('assign');
        Route::post('/start', [WorkOrderController::class, 'start'])->name('start');
        Route::post('/complete', [WorkOrderController::class, 'complete'])->name('complete');
        Route::post('/cancel', [WorkOrderController::class, 'cancel'])->name('cancel');
        Route::post('/notes', [WorkOrderController::class, 'note'])->name('notes.store');
        Route::post('/documents', [WorkOrderController::class, 'document'])
            ->middleware('throttle:document-uploads')
            ->name('documents.store');
    });

    // Customers of the current organization (CustomerPolicy: other organizations get 404).
    Route::middleware('organization')->prefix('customers')->name('customers.')->group(function () {
        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('/create', [CustomerController::class, 'create'])->name('create');
        Route::post('/', [CustomerController::class, 'store'])->name('store');

        Route::prefix('/{customer}')->whereUuid('customer')->group(function () {
            Route::get('/', [CustomerController::class, 'show'])->name('show');
            Route::get('/edit', [CustomerController::class, 'edit'])->name('edit');
            Route::put('/', [CustomerController::class, 'update'])->name('update');
            Route::post('/archive', [CustomerController::class, 'archive'])->name('archive');
            Route::post('/restore', [CustomerController::class, 'restore'])->name('restore');
            Route::post('/properties', [CustomerPropertyController::class, 'store'])->name('properties.store');
            Route::delete('/properties/{property}', [CustomerPropertyController::class, 'destroy'])
                ->whereUuid('property')
                ->name('properties.destroy');
        });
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

    Route::get('/property-invitations/{token}', [AcceptPropertyInvitationController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('property-invitations.show');
    Route::post('/property-invitations/{token}/accept', [AcceptPropertyInvitationController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware(['auth', 'verified'])
        ->name('property-invitations.accept');

    Route::get('/access-invitations/{token}', [AcceptAccessGrantController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->name('access-invitations.show');
    Route::post('/access-invitations/{token}/accept', [AcceptAccessGrantController::class, 'store'])
        ->where('token', '[A-Za-z0-9]{64}')
        ->middleware(['auth', 'verified'])
        ->name('access-invitations.accept');
});

// Public QR landing page (ADR 0010): random 43-character token, rate limited per IP.
Route::middleware('throttle:qr-scan')->group(function () {
    Route::get('/q/{token}', [QrScanController::class, 'show'])
        ->where('token', '[A-Za-z0-9_-]{43}')
        ->name('qr.show');
    Route::get('/q/{token}/open', [QrScanController::class, 'open'])
        ->where('token', '[A-Za-z0-9_-]{43}')
        ->middleware(['auth', 'verified'])
        ->name('qr.open');
});

// Payment provider webhook (ADR 0014): no session or CSRF; the payment is re-read from Mollie.
Route::post('/webhooks/mollie', MollieWebhookController::class)
    ->withoutMiddleware(PreventRequestForgery::class)
    ->middleware('throttle:billing-webhook')
    ->name('billing.webhooks.mollie');

// Local checkout for HOMEFLOW_BILLING_DRIVER=fake. Never registered in production.
if (config('homeflow.billing.driver') === 'fake' && ! app()->isProduction()) {
    Route::middleware(['auth', 'verified'])->prefix('billing/fake-checkout/{payment}')->where(['payment' => 'tr_fake_[A-Za-z0-9]+'])->group(function () {
        Route::get('/', [FakeCheckoutController::class, 'show'])->name('billing.fake-checkout.show');
        Route::post('/', [FakeCheckoutController::class, 'settle'])->name('billing.fake-checkout.settle');
    });
}
