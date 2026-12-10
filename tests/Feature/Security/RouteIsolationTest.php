<?php

use App\Models\Asset;
use App\Models\Customer;
use App\Models\Document;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route as RouteFacade;
use Illuminate\Support\Facades\Storage;

/*
 * Sprint 11 hardening: a sweep over EVERY route that takes a resource id. Two outsiders (a company
 * and a homeowner without any relation to the demo data) call each route with real ids of the demo
 * data. Every call must be refused (403/404) and must not change anything. A new route with a
 * resource parameter is covered automatically; an unknown parameter makes this test fail, so it
 * cannot silently be left out.
 */

/** Route parameters that carry a secret token instead of an id; covered by their own tests. */
const ISOLATION_TOKEN_ROUTES = ['password.reset', 'verification.verify', 'access-invitations.', 'invitations.', 'property-invitations.', 'qr.', 'billing.fake-checkout.'];

/** Tables whose content may change on a refused request (sessions, rate limits, logs). */
const ISOLATION_VOLATILE_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'audit_logs', 'migrations'];

beforeEach(function () {
    Storage::fake('documents');
    Notification::fake();
    $this->seed(DatabaseSeeder::class);
    OrganizationInvitation::factory()->for(Organization::query()->where('slug', 'demo-installaties')->firstOrFail())->create();
});

/**
 * Real ids from the demo data for every resource parameter, consistent with each other
 * (the asset belongs to the property in the same URL, and so on).
 *
 * @return array<string, string>
 */
function isolationParameters(Route $route): array
{
    $names = $route->parameterNames();
    $property = null;
    $values = [];

    $child = match (true) {
        in_array('asset', $names, true) => ['asset', Asset::query()->firstOrFail()],
        in_array('document', $names, true) => ['document', Document::query()->whereNotNull('property_id')->firstOrFail()],
        in_array('maintenancePlan', $names, true) => ['maintenancePlan', MaintenancePlan::query()->firstOrFail()],
        in_array('maintenanceTask', $names, true) => ['maintenanceTask', MaintenanceTask::query()->firstOrFail()],
        in_array('accessGrant', $names, true) => ['accessGrant', PropertyAccessGrant::query()->firstOrFail()],
        in_array('ownership', $names, true) => ['ownership', PropertyOwnership::query()->firstOrFail()],
        in_array('membership', $names, true) && str_starts_with($route->uri(), 'properties/') => ['membership', PropertyMembership::query()->firstOrFail()],
        in_array('invitation', $names, true) && str_starts_with($route->uri(), 'properties/') => ['invitation', PropertyInvitation::query()->firstOrFail()],
        default => null,
    };

    if ($child !== null) {
        /** @var Model $model */
        $model = $child[1];
        $values[$child[0]] = (string) $model->getKey();
        $property = (string) $model->getAttribute('property_id');
    }

    $demo = Organization::query()->where('slug', 'demo-installaties')->firstOrFail();

    foreach ($names as $name) {
        if (isset($values[$name])) {
            continue;
        }

        $values[$name] = match (true) {
            $name === 'property' && $property !== null => $property,
            $name === 'property' && in_array('customer', $names, true) => (string) Customer::query()->whereHas('properties')->firstOrFail()->properties()->firstOrFail()->getKey(),
            $name === 'property' => (string) PropertyOwnership::query()->firstOrFail()->property_id,
            $name === 'customer' && in_array('property', $names, true) => (string) Customer::query()->whereHas('properties')->firstOrFail()->getKey(),
            $name === 'customer' => (string) Customer::query()->firstOrFail()->getKey(),
            $name === 'workOrder' => (string) WorkOrder::query()->firstOrFail()->getKey(),
            $name === 'organization' => (string) $demo->getKey(),
            $name === 'member' => (string) OrganizationMember::query()->where('organization_id', $demo->id)->firstOrFail()->getKey(),
            $name === 'invitation' && str_starts_with($route->uri(), 'organization/') => (string) OrganizationInvitation::query()->where('organization_id', $demo->id)->firstOrFail()->getKey(),
            $name === 'invitation' => (string) PropertyInvitation::query()->firstOrFail()->getKey(),
            $name === 'payment' => (string) Payment::query()->where('organization_id', $demo->id)->firstOrFail()->getKey(),
            default => throw new RuntimeException("Route {$route->getName()} has a parameter '{$name}' the isolation sweep does not know. Add it to isolationParameters()."),
        };
    }

    return $values;
}

/**
 * A fingerprint of every table that holds business data.
 *
 * @return array<string, string>
 */
function isolationFingerprint(): array
{
    $tables = collect(DB::select('select tablename from pg_tables where schemaname = current_schema()'))
        ->pluck('tablename')
        ->reject(fn (string $table) => in_array($table, ISOLATION_VOLATILE_TABLES, true))
        ->sort()
        ->values();

    return $tables->mapWithKeys(fn (string $table) => [
        $table => (string) DB::table($table)->selectRaw('md5(coalesce(string_agg(t::text, \',\' order by t::text), \'\')) as hash')->fromRaw("{$table} as t")->value('hash'),
    ])->all();
}

/**
 * @return list<Route>
 */
function isolationRoutes(): array
{
    return collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $route) => $route->parameterNames() !== [])
        ->reject(fn (Route $route) => str_starts_with((string) $route->getName(), 'storage.'))
        ->reject(function (Route $route) {
            foreach (ISOLATION_TOKEN_ROUTES as $prefix) {
                if (str_starts_with((string) $route->getName(), $prefix)) {
                    return true;
                }
            }

            return false;
        })
        ->values()
        ->all();
}

it('refuses every resource route to outsiders without changing anything', function (string $outsider) {
    $user = User::factory()->create();

    if ($outsider === 'company') {
        memberOf(Organization::factory()->create(), user: $user);
    } else {
        propertyWithOwner($user);
    }

    $routes = isolationRoutes();
    expect(count($routes))->toBeGreaterThan(60);

    $before = isolationFingerprint();
    $leaks = [];

    foreach ($routes as $route) {
        $url = route((string) $route->getName(), isolationParameters($route), false);

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            $response = $this->actingAs($user)->call($method, $url, ['_token' => csrf_token()]);

            // Without any organization, organization routes stop at the middleware: it sends the
            // user to "create an organization" before any id is looked up.
            $stoppedWithoutOrganization = in_array('organization', $route->gatherMiddleware(), true)
                && $response->isRedirect(route('organizations.create'));

            if (! in_array($response->getStatusCode(), [403, 404], true) && ! $stoppedWithoutOrganization) {
                $leaks[] = "{$method} {$url} ({$route->getName()}) → {$response->getStatusCode()}";
            }
        }
    }

    expect($leaks)->toBe([])
        ->and(isolationFingerprint())->toBe($before);
})->with(['company', 'homeowner']);

it('knows the demo data it sweeps over', function () {
    // Guards the sweep itself: without these records the routes above would be tested with
    // ids that do not exist, which proves nothing.
    expect(Asset::query()->count())->toBeGreaterThan(0)
        ->and(Document::query()->whereNotNull('property_id')->count())->toBeGreaterThan(0)
        ->and(MaintenanceTask::query()->count())->toBeGreaterThan(0)
        ->and(WorkOrder::query()->count())->toBeGreaterThan(0)
        ->and(PropertyAccessGrant::query()->count())->toBeGreaterThan(0)
        ->and(PropertyMembership::query()->count())->toBeGreaterThan(0)
        ->and(PropertyInvitation::query()->count())->toBeGreaterThan(0)
        ->and(Payment::query()->count())->toBeGreaterThan(0);
});
