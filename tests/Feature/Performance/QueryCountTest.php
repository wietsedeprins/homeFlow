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
    // The demo owner must use two-factor authentication (ADR 0016).
    $this->manager->forceFill(User::factory()->withTwoFactor()->make()->only([
        'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at',
    ]))->save();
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

function growDemoData(Organization $company, User $homeowner): Property
{
    for ($i = 0; $i < 25; $i++) {
        [$property] = propertyWithOwner($i < 5 ? $homeowner : null);
        shareWith($property, $company, AccessPermission::Edit);
        Asset::factory()->count(3)->for($property)->create();
        $customer = Customer::factory()->for($company)->create();
        $customer->properties()->attach($property->id, ['id' => (string) Str::uuid()]);
        WorkOrder::factory()->for($company)->for($property)->create();
    }

    $busy = Property::query()->latest('created_at')->firstOrFail();
    Asset::factory()->count(20)->for($busy)->create();

    return $busy;
}

it('keeps the number of queries per page constant as the data grows', function () {
    $before = queriesPerPage($this->manager, QUERY_COUNT_PAGES);
    $homeBefore = queriesPerPage($this->homeowner, ['/dashboard', '/properties']);

    $busy = growDemoData($this->company, $this->homeowner);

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
    $quiet = Asset::query()->where('property_id', '!=', $busy->id)->latest('created_at')->firstOrFail()->property_id;
    $quietCount = queriesPerPage($this->manager, ["/properties/{$quiet}"]);
    $busyCount = queriesPerPage($this->manager, ["/properties/{$busy->id}"]);
    expect(array_sum($busyCount) - array_sum($quietCount))->toBeLessThanOrEqual(3)
        ->and(array_sum($busyCount))->toBeLessThanOrEqual(QUERY_COUNT_MAX);
});
