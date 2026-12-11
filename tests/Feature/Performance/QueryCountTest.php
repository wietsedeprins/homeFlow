<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Models\Asset;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Property;
use App\Models\User;
use App\Models\WorkOrder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/*
 * Sprint 11 performance baseline: the number of database queries per page must not grow with
 * the amount of data (no N+1). Each page is measured on the demo data, then again after adding
 * many more properties, installations, customers and work orders.
 */

/** Pages of a company user and of a homeowner. */
const QUERY_COUNT_PAGES = ['/dashboard', '/properties', '/customers', '/work-orders', '/organization/members', '/organization/billing'];

/** Upper bound per page: generous, but catches a query per row immediately. */
const QUERY_COUNT_MAX = 45;

beforeEach(function () {
    Storage::fake('documents');
    Notification::fake();
    $this->seed(DatabaseSeeder::class);
    $this->company = Organization::query()->where('slug', 'demo-installaties')->firstOrFail();
    $this->manager = User::query()->where('email', 'eigenaar@homeflow.test')->firstOrFail();
    $this->homeowner = User::query()->where('email', 'home@homeflow.test')->firstOrFail();
});

function countQueries(Closure $request): int
{
    $count = 0;
    DB::listen(function () use (&$count) {
        $count++;
    });

    $request();

    return $count;
}

/**
 * @param  list<string>  $urls
 * @return array<string, int>
 */
function queriesPerPage(User $user, array $urls): array
{
    $counts = [];

    foreach ($urls as $url) {
        test()->actingAs($user)->get($url)->assertOk();
        $counts[$url] = countQueries(fn () => test()->actingAs($user)->get($url)->assertOk());
    }

    return $counts;
}

/**
 * @return array{0: Property, 1: Property} a home with 3 installations and one with 23
 */
function growDemoData(Organization $company, User $homeowner): array
{
    $grown = [];

    for ($i = 0; $i < 25; $i++) {
        [$property] = propertyWithOwner($i < 5 ? $homeowner : null);
        $grown[] = $property;
        shareWith($property, $company, AccessPermission::Edit);
        Asset::factory()->count(3)->for($property)->create();
        $customer = Customer::factory()->for($company)->create();
        $customer->properties()->attach($property->id, ['id' => (string) Str::uuid()]);
        WorkOrder::factory()->for($company)->for($property)->create();
    }

    // Pick the homes explicitly: created_at has second precision, so "latest" could also return
    // a demo home with more relations, which made the comparison below flaky.
    [$quiet, $busy] = [$grown[23], $grown[24]];
    Asset::factory()->count(20)->for($busy)->create();

    return [$quiet, $busy];
}

it('keeps the number of queries per page constant as the data grows', function () {
    $before = queriesPerPage($this->manager, QUERY_COUNT_PAGES);
    $homeBefore = queriesPerPage($this->homeowner, ['/dashboard', '/properties']);

    [$quiet, $busy] = growDemoData($this->company, $this->homeowner);

    $after = queriesPerPage($this->manager, QUERY_COUNT_PAGES);
    $homeAfter = queriesPerPage($this->homeowner, ['/dashboard', '/properties']);

    foreach ([[$before, $after], [$homeBefore, $homeAfter]] as [$small, $large]) {
        foreach ($large as $url => $count) {
            expect($count)->toBeLessThanOrEqual(QUERY_COUNT_MAX, "{$url}: {$count} queries")
                // A few extra queries are fine (e.g. a filter list that appears with more data);
                // a query per row is not.
                ->and($count - $small[$url])->toBeLessThanOrEqual(3, "{$url}: {$small[$url]} → {$count} queries");
        }
    }

    // The detail page of a home with 23 installations needs no more queries than one with 3.
    $quietCount = queriesPerPage($this->manager, ["/properties/{$quiet->id}"]);
    $busyCount = queriesPerPage($this->manager, ["/properties/{$busy->id}"]);
    expect(array_sum($busyCount) - array_sum($quietCount))->toBeLessThanOrEqual(3)
        ->and(array_sum($busyCount))->toBeLessThanOrEqual(QUERY_COUNT_MAX);
});
