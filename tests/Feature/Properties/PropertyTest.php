<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Enums\PropertyRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Inertia\Testing\AssertableInertia as Assert;

$address = [
    'name' => 'Ons huis',
    'street' => 'Teststraat',
    'house_number' => '1',
    'unit' => '',
    'postal_code' => '9000',
    'city' => 'Testgem',
];

it('lets a verified user create a property and become its owner', function () use ($address) {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->post('/properties', $address);

    $property = Property::query()->sole();
    $response->assertRedirect("/properties/{$property->id}");
    expect($property->unit)->toBeNull()
        ->and($property->country_code)->toBe('BE')
        ->and($property->currentOwnerships()->sole()->user_id)->toBe($user->id)
        ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_CREATED)->count())->toBe(1);
});

it('validates the address', function () {
    $this->actingAs(User::factory()->create())
        ->post('/properties', ['name' => 'X', 'street' => '', 'house_number' => str_repeat('9', 21)])
        ->assertSessionHasErrors(['name', 'street', 'house_number', 'postal_code', 'city']);

    expect(Property::query()->count())->toBe(0);
});

it('does not let an unverified user create a property', function () use ($address) {
    $this->actingAs(User::factory()->unverified()->create())->post('/properties', $address)->assertRedirect('/email/verify');

    expect(Property::query()->count())->toBe(0);
});

it('lets an owner update the property and logs only the changed field names', function () use ($address) {
    [$property, $owner] = propertyWithOwner();

    $this->actingAs($owner)->put("/properties/{$property->id}", [...$address, 'city' => 'Nieuwgem'])->assertRedirect();

    expect($property->fresh()?->city)->toBe('Nieuwgem');
    $log = AuditLog::query()->where('event', AuditEvent::PROPERTY_UPDATED)->sole();
    expect($log->metadata['fields'])->toContain('city')
        ->and(json_encode($log->metadata))->not->toContain('Nieuwgem');
});

it('returns 404 to anyone without a relation to the property', function () use ($address) {
    [$property] = propertyWithOwner();
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get("/properties/{$property->id}")->assertNotFound();
    $this->actingAs($stranger)->put("/properties/{$property->id}", $address)->assertNotFound();
});

it('lets a member read but not change the property', function () use ($address) {
    [$property] = propertyWithOwner();
    $member = User::factory()->create();
    PropertyMembership::factory()->for($property)->for($member)->role(PropertyRole::Family)->create();

    $this->actingAs($member)->get("/properties/{$property->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('relation', 'member')
            ->where('can.update', false)
            ->where('can.manageAccess', false)
            ->missing('grants')
            ->missing('invitations')
        );
    $this->actingAs($member)->put("/properties/{$property->id}", $address)->assertForbidden();
});

it('lists only the user\'s own and shared properties', function () {
    [$mine, $me] = propertyWithOwner();
    propertyWithOwner();
    $organization = Organization::factory()->create();
    memberOf($organization, OrganizationRole::Manager, $me);
    [$shared] = propertyWithOwner();
    shareWith($shared, $organization);

    $this->actingAs($me)->get('/properties')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Properties/Index')
            ->has('personal', 1)
            ->where('personal.0.id', $mine->id)
            ->has('shared.data', 1)
            ->where('shared.data.0.id', $shared->id)
        );
});

it('does not show people (names, e-mail addresses) to organizations', function () {
    [$property] = propertyWithOwner();
    $organization = Organization::factory()->create();
    $manager = memberOf($organization, OrganizationRole::Manager);
    shareWith($property, $organization, AccessPermission::Edit);

    $this->actingAs($manager)->get("/properties/{$property->id}")
        ->assertInertia(fn (Assert $page) => $page->where('relation', 'organization')->where('people', null));
});
