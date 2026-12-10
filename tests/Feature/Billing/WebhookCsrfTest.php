<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Router;

/*
 * Pentest finding PT-01: unit tests skip the CSRF check, so a webhook that is not really exempt
 * still passes them. Check the middleware each route would actually run.
 */

function runsCsrfCheck(string $routeName): bool
{
    app(Kernel::class); // registers the middleware groups on the router
    $router = app(Router::class);
    $route = $router->getRoutes()->getByName($routeName);

    return collect($router->resolveMiddleware($route->gatherMiddleware(), $route->excludedMiddleware()))
        ->filter(fn ($name) => is_string($name))
        ->contains(fn (string $name) => is_a(explode(':', $name)[0], PreventRequestForgery::class, true));
}

it('exempts the Mollie webhook from the CSRF check', function () {
    expect(runsCsrfCheck('billing.webhooks.mollie'))->toBeFalse();
});

it('keeps the CSRF check on the other state-changing web routes', function (string $routeName) {
    expect(runsCsrfCheck($routeName))->toBeTrue();
})->with(['login.store', 'logout', 'properties.store', 'organization.invitations.store', 'two-factor.login.store']);
