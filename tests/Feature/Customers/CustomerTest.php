<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Customers\Enums\CustomerStatus;
use App\Domain\Customers\Enums\CustomerType;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    $this->company = Organization::factory()->create();
    $this->manager = memberOf($this->company, OrganizationRole::Manager);
});

function customerInput(array $overrides = []): array
{
    return [
        'customer_type' => 'private',
        'display_name' => 'Jan Testklant',
        'email' => 'Jan.Testklant@Example.test',
        'phone' => '+32 9 123 45 67',
        ...$overrides,
    ];
}

describe('managing customers', function () {
    it('creates a customer in the current organization, with audit', function () {
        $this->actingAs($this->manager)->post('/customers', customerInput([
            'organization_id' => Organization::factory()->create()->id, // ignored: never mass assigned
        ]))->assertRedirect();

        $customer = Customer::query()->sole();
        expect($customer->organization_id)->toBe($this->company->id)
            ->and($customer->email)->toBe('jan.testklant@example.test')
            ->and($customer->created_by_user_id)->toBe($this->manager->id)
            ->and(AuditLog::query()->where('event', AuditEvent::CUSTOMER_CREATED)->sole()->organization_id)->toBe($this->company->id);
    });

    it('creates a business customer with a complete, validated address', function () {
        $this->actingAs($this->manager)->post('/customers', customerInput([
            'customer_type' => 'business',
            'company_name' => 'Testbedrijf BV',
            'vat_number' => 'be 0123.456.789',
            'street' => 'Voorbeeldlaan',
            'house_number' => '5',
            'postal_code' => '1234ab',
            'city' => 'Voorbeeldstad',
            'country_code' => 'NL',
        ]))->assertSessionHasNoErrors();

        $customer = Customer::query()->sole();
        expect($customer->customer_type)->toBe(CustomerType::Business)
            ->and($customer->vat_number)->toBe('BE0123456789')
            ->and($customer->postal_code)->toBe('1234 AB')
            ->and($customer->addressLine())->toBe('Voorbeeldlaan 5, 1234 AB Voorbeeldstad');
    });

    it('validates customer details', function (array $input, string $field) {
        $this->actingAs($this->manager)->post('/customers', customerInput($input))->assertSessionHasErrors($field);
        expect(Customer::query()->count())->toBe(0);
    })->with([
        'missing name' => [['display_name' => ''], 'display_name'],
        'unknown type' => [['customer_type' => 'vip'], 'customer_type'],
        'business without company name' => [['customer_type' => 'business'], 'company_name'],
        'invalid e-mail' => [['email' => 'geen-email'], 'email'],
        'invalid phone' => [['phone' => 'bel me'], 'phone'],
        'incomplete address' => [['street' => 'Teststraat'], 'street'],
        'invalid postal code' => [['street' => 'Teststraat', 'house_number' => '1', 'postal_code' => '12', 'city' => 'Testgem'], 'postal_code'],
    ]);

    it('drops company fields for a private customer', function () {
        $this->actingAs($this->manager)->post('/customers', customerInput(['company_name' => 'X', 'vat_number' => 'BE0123456789']));

        expect(Customer::query()->sole()->company_name)->toBeNull()->and(Customer::query()->sole()->vat_number)->toBeNull();
    });

    it('updates a customer and logs only field names', function () {
        $customer = Customer::factory()->for($this->company)->create();

        $this->actingAs($this->manager)->put("/customers/{$customer->id}", customerInput(['display_name' => 'Nieuwe Naam']))
            ->assertRedirect("/customers/{$customer->id}");

        $log = AuditLog::query()->where('event', AuditEvent::CUSTOMER_UPDATED)->sole();
        expect($customer->fresh()->display_name)->toBe('Nieuwe Naam')
            ->and($log->metadata['fields'])->toContain('display_name')
            ->and(json_encode($log->metadata))->not->toContain('Nieuwe Naam');
    });

    it('archives and restores a customer; an archived customer is read only', function () {
        $customer = Customer::factory()->for($this->company)->create();

        $this->actingAs($this->manager)->post("/customers/{$customer->id}/archive")->assertRedirect();
        expect($customer->fresh()->status)->toBe(CustomerStatus::Archived);

        $this->actingAs($this->manager)->put("/customers/{$customer->id}", customerInput())->assertForbidden();
        $this->actingAs($this->manager)->get("/customers/{$customer->id}/edit")->assertForbidden();
        $this->actingAs($this->manager)->get("/customers/{$customer->id}")->assertOk();

        $this->actingAs($this->manager)->post("/customers/{$customer->id}/restore")->assertRedirect();
        expect($customer->fresh()->status)->toBe(CustomerStatus::Active)
            ->and(AuditLog::query()->whereIn('event', [AuditEvent::CUSTOMER_ARCHIVED, AuditEvent::CUSTOMER_RESTORED])->count())->toBe(2);
    });
});

describe('roles', function () {
    it('lets a viewer read but not change customers', function () {
        $viewer = memberOf($this->company, OrganizationRole::Viewer);
        $customer = Customer::factory()->for($this->company)->create();

        $this->actingAs($viewer)->get('/customers')->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.create', false));
        $this->actingAs($viewer)->get("/customers/{$customer->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update', false)->where('can.archive', false));
        $this->actingAs($viewer)->post('/customers', customerInput())->assertForbidden();
        $this->actingAs($viewer)->put("/customers/{$customer->id}", customerInput())->assertForbidden();
        $this->actingAs($viewer)->post("/customers/{$customer->id}/archive")->assertForbidden();
        $this->actingAs($viewer)->get('/customers/create')->assertForbidden();
    });

    it('gives a technician no customer data at all', function () {
        $technician = memberOf($this->company, OrganizationRole::Technician);
        $customer = Customer::factory()->for($this->company)->create();

        $this->actingAs($technician)->get('/customers')->assertForbidden();
        $this->actingAs($technician)->get("/customers/{$customer->id}")->assertForbidden();
        $this->actingAs($technician)->put("/customers/{$customer->id}", customerInput())->assertNotFound();
        $this->actingAs($technician)->post('/customers', customerInput())->assertForbidden();
    });

    it('sends users without an organization to create one', function () {
        $this->actingAs(User::factory()->create())->get('/customers')->assertRedirect('/organizations/create');
    });
});

describe('tenant isolation', function () {
    beforeEach(function () {
        $this->foreign = Customer::factory()->for(Organization::factory()->create())->create(['display_name' => 'Vreemde Klant']);
    });

    it('never lists customers of another organization', function () {
        Customer::factory()->for($this->company)->create(['display_name' => 'Eigen Klant']);

        $this->actingAs($this->manager)->get('/customers')->assertInertia(fn (Assert $page) => $page
            ->has('customers.data', 1)
            ->where('customers.data.0.displayName', 'Eigen Klant'));
        $this->actingAs($this->manager)->get('/customers?q=Vreemde')->assertInertia(fn (Assert $page) => $page->has('customers.data', 0));
    });

    it('returns 404 for every action on a customer of another organization', function () {
        $id = $this->foreign->id;

        $this->actingAs($this->manager)->get("/customers/{$id}")->assertNotFound();
        $this->actingAs($this->manager)->get("/customers/{$id}/edit")->assertNotFound();
        $this->actingAs($this->manager)->put("/customers/{$id}", customerInput())->assertNotFound();
        $this->actingAs($this->manager)->post("/customers/{$id}/archive")->assertNotFound();
        $this->actingAs($this->manager)->post("/customers/{$id}/restore")->assertNotFound();
        $this->actingAs($this->manager)->post("/customers/{$id}/properties", ['property_id' => $id])->assertNotFound();

        expect($this->foreign->fresh()->display_name)->toBe('Vreemde Klant');
    });

    it('follows the organization context when a user belongs to two organizations', function () {
        memberOf($this->foreign->organization, OrganizationRole::Owner, $this->manager);

        $this->actingAs($this->manager)->put("/organizations/{$this->company->id}/switch");
        $this->actingAs($this->manager)->get("/customers/{$this->foreign->id}")->assertNotFound();

        $this->actingAs($this->manager)->put("/organizations/{$this->foreign->organization_id}/switch");
        $this->actingAs($this->manager)->get("/customers/{$this->foreign->id}")->assertOk();
    });
});

describe('search and filters', function () {
    beforeEach(function () {
        Customer::factory()->for($this->company)->create(['display_name' => 'Anna Peeters', 'city' => 'Testgem']);
        Customer::factory()->for($this->company)->business()->create(['display_name' => 'Bart Bouw', 'email' => 'info@bouw.example.test']);
        Customer::factory()->for($this->company)->archived()->create(['display_name' => 'Oude Klant']);
    });

    it('searches on name, e-mail and city, case-insensitively', function (string $q, array $names) {
        $this->actingAs($this->manager)->get('/customers?q='.urlencode($q))
            ->assertInertia(fn (Assert $page) => $page->where('customers.data', fn ($rows) => collect($rows)->pluck('displayName')->all() === $names));
    })->with([
        'name' => ['peeters', ['Anna Peeters']],
        'e-mail' => ['BOUW.example', ['Bart Bouw']],
        'city' => ['testgem', ['Anna Peeters']],
        'wildcard is literal' => ['%', []],
    ]);

    it('filters on type and status', function () {
        $this->actingAs($this->manager)->get('/customers?type=business')
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.displayName', 'Bart Bouw'));
        $this->actingAs($this->manager)->get('/customers?status=archived')
            ->assertInertia(fn (Assert $page) => $page->has('customers.data', 1)->where('customers.data.0.displayName', 'Oude Klant'));
        $this->actingAs($this->manager)->get('/customers?status=deleted')->assertSessionHasErrors('status');
    });
});

describe('customer properties', function () {
    beforeEach(function () {
        $this->customer = Customer::factory()->for($this->company)->create();
        [$this->property, $this->owner] = propertyWithOwner();
        $this->grant = shareWith($this->property, $this->company, AccessPermission::View);
        $this->url = "/customers/{$this->customer->id}/properties";
    });

    it('links and unlinks a property the organization can access, with audit', function () {
        $this->actingAs($this->manager)->post($this->url, ['property_id' => $this->property->id])->assertSessionHasNoErrors();

        $this->actingAs($this->manager)->get("/customers/{$this->customer->id}")->assertInertia(fn (Assert $page) => $page
            ->has('properties', 1)
            ->where('properties.0.id', $this->property->id)
            ->has('linkableProperties', 0));

        $this->actingAs($this->manager)->post($this->url, ['property_id' => $this->property->id])->assertSessionHasErrors('property_id');

        $this->actingAs($this->manager)->delete("{$this->url}/{$this->property->id}")->assertRedirect();
        expect($this->customer->properties()->count())->toBe(0)
            ->and(AuditLog::query()->whereIn('event', [AuditEvent::CUSTOMER_PROPERTY_LINKED, AuditEvent::CUSTOMER_PROPERTY_UNLINKED])->count())->toBe(2);
    });

    it('refuses properties the organization cannot access, without saying whether they exist', function () {
        [$private] = propertyWithOwner();

        $this->actingAs($this->manager)->post($this->url, ['property_id' => $private->id])->assertSessionHasErrors('property_id');
        $this->actingAs($this->manager)->post($this->url, ['property_id' => '00000000-0000-4000-8000-000000000000'])->assertSessionHasErrors('property_id');

        expect($this->customer->properties()->count())->toBe(0);
    });

    it('never gives access through a link and hides linked properties once access ends', function () {
        $this->actingAs($this->manager)->post($this->url, ['property_id' => $this->property->id]);

        $this->actingAs($this->owner)->delete("/properties/{$this->property->id}/access-grants/{$this->grant->id}");

        $this->actingAs($this->manager)->get("/properties/{$this->property->id}")->assertNotFound();
        $this->actingAs($this->manager)->get("/customers/{$this->customer->id}")->assertInertia(fn (Assert $page) => $page->has('properties', 0));
    });

    it('shows the organization\'s customers on the property, not those of other organizations', function () {
        $this->actingAs($this->manager)->post($this->url, ['property_id' => $this->property->id]);
        $other = Organization::factory()->create();
        shareWith($this->property, $other);
        $otherCustomer = Customer::factory()->for($other)->create();
        $otherCustomer->properties()->attach($this->property->id, ['id' => (string) str()->uuid()]);

        $this->actingAs($this->manager)->get("/properties/{$this->property->id}")->assertInertia(fn (Assert $page) => $page
            ->has('customers', 1)
            ->where('customers.0.id', $this->customer->id));
        // Owners do not see the companies' customer records.
        $this->actingAs($this->owner)->get("/properties/{$this->property->id}")->assertInertia(fn (Assert $page) => $page->where('customers', null));
    });

    it('does not let a viewer or an archived customer change links', function () {
        $viewer = memberOf($this->company, OrganizationRole::Viewer);
        $this->actingAs($viewer)->post($this->url, ['property_id' => $this->property->id])->assertForbidden();

        $this->customer->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
        $this->actingAs($this->manager)->post($this->url, ['property_id' => $this->property->id])->assertForbidden();
    });
});
