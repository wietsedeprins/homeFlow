<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Enums\PropertyStatus;
use App\Domain\Properties\Enums\PropertyType;
use App\Domain\Properties\Notifications\PropertyInvitationNotification;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

function address(array $overrides = []): array
{
    return [
        'name' => 'Testwoning',
        'street' => 'Teststraat',
        'house_number' => '12a',
        'postal_code' => '9000',
        'city' => 'Testgem',
        'country_code' => 'BE',
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
});

describe('address validation and details', function () {
    it('stores type, construction year and area and normalizes the address', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/properties', address([
            'street' => '  Teststraat ',
            'house_number' => '12b',
            'property_type' => 'apartment',
            'construction_year' => '1998',
            'living_area_m2' => '95',
        ]))->assertRedirect();

        $property = Property::query()->sole();
        expect($property->property_type)->toBe(PropertyType::Apartment)
            ->and($property->construction_year)->toBe(1998)
            ->and($property->living_area_m2)->toBe(95)
            ->and($property->street)->toBe('Teststraat')
            ->and($property->house_number)->toBe('12B');
    });

    it('normalizes Dutch and Luxembourg postal codes', function (string $country, string $input, string $stored) {
        $this->actingAs(User::factory()->create())
            ->post('/properties', address(['country_code' => $country, 'postal_code' => $input]))
            ->assertSessionHasNoErrors();

        expect(Property::query()->sole()->postal_code)->toBe($stored);
    })->with([
        'NL without space' => ['NL', '1234ab', '1234 AB'],
        'NL with space' => ['nl', '1234 AB', '1234 AB'],
        'LU with prefix' => ['LU', 'L-1234', '1234'],
        'BE' => ['BE', ' 9000 ', '9000'],
    ]);

    it('rejects invalid postal codes, house numbers, countries and values', function (array $input, string $field) {
        $this->actingAs(User::factory()->create())
            ->post('/properties', address($input))
            ->assertSessionHasErrors($field);

        expect(Property::query()->count())->toBe(0);
    })->with([
        'BE postal code too short' => [['postal_code' => '900'], 'postal_code'],
        'BE postal code starts with 0' => [['postal_code' => '0900'], 'postal_code'],
        'NL postal code without letters' => [['country_code' => 'NL', 'postal_code' => '1234'], 'postal_code'],
        'unsupported country' => [['country_code' => 'FR'], 'country_code'],
        'house number without digit' => [['house_number' => 'bis'], 'house_number'],
        'unknown type' => [['property_type' => 'castle'], 'property_type'],
        'year in the far future' => [['construction_year' => (string) (now()->year + 10)], 'construction_year'],
        'zero area' => [['living_area_m2' => '0'], 'living_area_m2'],
    ]);
});

describe('archiving', function () {
    beforeEach(function () {
        [$this->property, $this->owner] = propertyWithOwner();
        $this->url = "/properties/{$this->property->id}";
    });

    it('lets an owner archive and restore a property, with audit', function () {
        $this->actingAs($this->owner)->post("{$this->url}/archive")->assertRedirect($this->url);
        expect($this->property->fresh()->status)->toBe(PropertyStatus::Archived);

        $this->actingAs($this->owner)->get($this->url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('property.isArchived', true)->where('can.update', false)->where('can.restore', true));

        $this->actingAs($this->owner)->post("{$this->url}/restore")->assertRedirect($this->url);
        expect($this->property->fresh()->status)->toBe(PropertyStatus::Active)
            ->and($this->property->fresh()->archived_at)->toBeNull()
            ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_ARCHIVED)->count())->toBe(1)
            ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_RESTORED)->count())->toBe(1);
    });

    it('makes an archived property read only, also for its owner', function () {
        $this->actingAs($this->owner)->post("{$this->url}/archive");

        $this->actingAs($this->owner)->put($this->url, address())->assertForbidden();
        $this->actingAs($this->owner)->post("{$this->url}/access-grants", ['email' => 'firma@example.test', 'permission' => 'view'])
            ->assertSessionHasErrors('email');
        expect(PropertyAccessGrant::query()->count())->toBe(0);
    });

    it('keeps archived properties readable for members but not changeable by them', function () {
        $member = User::factory()->create();
        PropertyMembership::factory()->for($this->property)->for($member)->create();
        $this->actingAs($this->owner)->post("{$this->url}/archive");

        $this->actingAs($member)->get($this->url)->assertOk();
        $this->actingAs($member)->post("{$this->url}/archive")->assertForbidden();
        $this->actingAs($member)->post("{$this->url}/restore")->assertForbidden();
    });

    it('hides an archived property from organizations with a grant', function () {
        $company = Organization::factory()->create();
        $manager = memberOf($company, OrganizationRole::Manager);
        shareWith($this->property, $company, AccessPermission::Edit);

        $this->actingAs($this->owner)->post("{$this->url}/archive");

        $this->actingAs($manager)->get($this->url)->assertNotFound();
        $this->actingAs($manager)->post("{$this->url}/restore")->assertNotFound();
        $this->actingAs($manager)->get('/properties')->assertInertia(fn (Assert $page) => $page->where('shared.data', []));

        $this->actingAs($this->owner)->post("{$this->url}/restore");
        $this->actingAs($manager)->get($this->url)->assertOk();
    });

    it('does not let an organization with a grant archive a property that has an owner', function () {
        $company = Organization::factory()->create();
        $manager = memberOf($company, OrganizationRole::Manager);
        shareWith($this->property, $company, AccessPermission::Edit);

        $this->actingAs($manager)->post("{$this->url}/archive")->assertForbidden();
        $this->actingAs(User::factory()->create())->post("{$this->url}/archive")->assertNotFound();
        expect($this->property->fresh()->isArchived())->toBeFalse();
    });
});

describe('properties registered by an organization', function () {
    beforeEach(function () {
        $this->company = Organization::factory()->create();
        $this->manager = memberOf($this->company, OrganizationRole::Manager);
    });

    function registerForCompany(object $test, User $actor, array $extra = [])
    {
        return $test->actingAs($actor)->post('/properties', address(['register_as' => 'organization', ...$extra]));
    }

    it('creates a property without owner and an accepted edit grant for the organization', function () {
        registerForCompany($this, $this->manager)->assertRedirect();

        $property = Property::query()->sole();
        $grant = PropertyAccessGrant::query()->sole();

        expect($property->hasOwner())->toBeFalse()
            ->and($grant->grantee_organization_id)->toBe($this->company->id)
            ->and($grant->permission)->toBe(AccessPermission::Edit)
            ->and($grant->accepted_at)->not->toBeNull()
            ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_CREATED)->sole()->organization_id)->toBe($this->company->id);

        $this->actingAs($this->manager)->get("/properties/{$property->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('relation', 'organization')
                ->where('property.hasOwner', false)
                ->where('can.update', true)
                ->where('can.inviteOwner', true)
                ->where('can.archive', true)
                ->where('can.manageAccess', false));

        Notification::assertNothingSent();
    });

    it('can link the new property to one of its customers', function () {
        $customer = Customer::factory()->for($this->company)->create();

        registerForCompany($this, $this->manager, ['customer_id' => $customer->id])->assertRedirect();

        expect($customer->properties()->count())->toBe(1);
    });

    it('refuses a customer of another organization or an archived customer', function (string $case) {
        $customer = $case === 'archived'
            ? Customer::factory()->for($this->company)->archived()->create()
            : Customer::factory()->create();

        registerForCompany($this, $this->manager, ['customer_id' => $customer->id])->assertSessionHasErrors('customer_id');

        expect(Property::query()->count())->toBe(0);
    })->with(['other organization', 'archived']);

    it('refuses roles without the permission to register properties', function (OrganizationRole $role) {
        $user = memberOf($this->company, $role);

        registerForCompany($this, $user)->assertForbidden();
        expect(Property::query()->count())->toBe(0);
    })->with([OrganizationRole::Technician, OrganizationRole::Viewer]);

    it('refuses registering for an organization without being a member', function () {
        registerForCompany($this, User::factory()->create())->assertForbidden();
    });

    it('lets the organization invite the first owner, who then takes control', function () {
        registerForCompany($this, $this->manager);
        $property = Property::query()->sole();
        $url = "/properties/{$property->id}";

        $this->actingAs($this->manager)->post("{$url}/invitations", ['email' => 'nieuwe.eigenaar@example.test', 'role' => 'owner'])
            ->assertSessionHasNoErrors();
        // Only an owner can invite family or residents.
        $this->actingAs($this->manager)->post("{$url}/invitations", ['email' => 'familie@example.test', 'role' => 'family'])
            ->assertForbidden();

        $owner = User::factory()->create(['email' => 'nieuwe.eigenaar@example.test']);
        $token = sentToken(PropertyInvitationNotification::class, 'nieuwe.eigenaar@example.test');
        $this->actingAs($owner)->post("/property-invitations/{$token}/accept")->assertRedirect($url);

        expect($property->fresh()->hasOwner())->toBeTrue();

        // Now the owner decides: the organization keeps its edit grant but no longer stewards.
        $this->actingAs($this->manager)->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.inviteOwner', false)->where('can.archive', false)->where('can.update', true));
        $this->actingAs($this->manager)->post("{$url}/invitations", ['email' => 'tweede@example.test', 'role' => 'owner'])->assertForbidden();

        $grant = PropertyAccessGrant::query()->sole();
        $this->actingAs($owner)->delete("{$url}/access-grants/{$grant->id}")->assertRedirect();
        $this->actingAs($this->manager)->get($url)->assertNotFound();
    });

    it('lets the steward revoke its own owner invitation', function () {
        registerForCompany($this, $this->manager);
        $property = Property::query()->sole();
        $this->actingAs($this->manager)->post("/properties/{$property->id}/invitations", ['email' => 'x@example.test', 'role' => 'owner']);
        $invitation = $property->invitations()->sole();

        $this->actingAs($this->manager)->delete("/properties/{$property->id}/invitations/{$invitation->id}")->assertRedirect();
        expect($invitation->fresh()->revoked_at)->not->toBeNull();
    });

    it('lets the steward archive and restore an ownerless property and lists it in the archive', function () {
        registerForCompany($this, $this->manager);
        $property = Property::query()->sole();
        $url = "/properties/{$property->id}";

        $this->actingAs($this->manager)->post("{$url}/archive")->assertRedirect();
        $this->actingAs($this->manager)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.restore', true));
        $this->actingAs($this->manager)->get('/properties')->assertInertia(fn (Assert $page) => $page
            ->where('shared.data', [])
            ->has('stewardedArchive', 1)
            ->where('stewardedArchive.0.id', $property->id));
        expect(AuditLog::query()->where('event', AuditEvent::PROPERTY_ARCHIVED)->sole()->organization_id)->toBe($this->company->id);

        // A viewer of the same organization does not steward.
        $viewer = memberOf($this->company, OrganizationRole::Viewer);
        $this->actingAs($viewer)->get($url)->assertNotFound();

        $this->actingAs($this->manager)->post("{$url}/restore")->assertRedirect();
        expect($property->fresh()->isArchived())->toBeFalse();
    });

    it('gives another organization nothing', function () {
        registerForCompany($this, $this->manager);
        $property = Property::query()->sole();
        $outsider = memberOf(Organization::factory()->create(), OrganizationRole::Owner);

        foreach (['get' => '', 'put' => '', 'post' => '/archive'] as $method => $suffix) {
            $this->actingAs($outsider)->{$method}("/properties/{$property->id}{$suffix}", address())->assertNotFound();
        }
        $this->actingAs($outsider)->post("/properties/{$property->id}/invitations", ['email' => 'a@example.test', 'role' => 'owner'])->assertNotFound();
    });
});

describe('overview', function () {
    it('searches on name, street and city', function () {
        [$property, $owner] = propertyWithOwner();
        $property->update(['name' => 'Zeezicht', 'city' => 'Testgem']);
        propertyWithOwner($owner)[0]->update(['name' => 'Bergzicht', 'city' => 'Demodorp']);

        $this->actingAs($owner)->get('/properties?q=zee')->assertInertia(fn (Assert $page) => $page
            ->has('personal', 1)->where('personal.0.name', 'Zeezicht'));
        $this->actingAs($owner)->get('/properties?q=demodorp')->assertInertia(fn (Assert $page) => $page
            ->has('personal', 1)->where('personal.0.name', 'Bergzicht'));
        $this->actingAs($owner)->get('/properties?q=%25')->assertInertia(fn (Assert $page) => $page->has('personal', 0));
    });

    it('shows archived personal properties marked as archived', function () {
        [, $owner] = propertyWithOwner();
        $archived = Property::factory()->archived()->create();
        PropertyOwnership::factory()->for($archived)->for($owner)->create();

        $this->actingAs($owner)->get('/properties')->assertInertia(fn (Assert $page) => $page
            ->has('personal', 2)
            ->where('personal', fn ($items) => collect($items)->firstWhere('id', $archived->id)['isArchived'] === true));
    });
});
