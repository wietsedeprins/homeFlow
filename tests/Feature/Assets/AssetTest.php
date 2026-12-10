<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Assets\AssetCategorySync;
use App\Domain\Assets\Enums\AssetStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PropertyMembership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    [$this->property, $this->owner] = propertyWithOwner();
    $this->url = "/properties/{$this->property->id}/assets";
    $this->heatPump = AssetCategory::query()->where('slug', 'heat_pump')->sole();
});

function assetInput(AssetCategory $category, array $overrides = []): array
{
    return [
        'asset_category_id' => $category->id,
        'name' => 'Warmtepomp keuken',
        'brand' => 'Testmerk',
        'model' => 'HP-8',
        'serial_number' => 'SN-0001',
        'installation_date' => '2024-05-01',
        'warranty_until' => '2029-05-01',
        'status' => 'in_use',
        'field_values' => ['heat_pump_type' => 'Lucht-water', 'power_kw' => '8.5', 'refrigerant' => 'R32'],
        ...$overrides,
    ];
}

describe('categories', function () {
    it('loads the platform categories through the migration, idempotently', function () {
        $categories = AssetCategory::query()->count();
        expect($categories)->toBeGreaterThan(5)
            ->and($this->heatPump->fields()->pluck('field_key')->all())->toBe(['heat_pump_type', 'power_kw', 'refrigerant']);

        app(AssetCategorySync::class)->sync();
        app(AssetCategorySync::class)->sync();

        expect(AssetCategory::query()->count())->toBe($categories);
    });

    it('adds a category from config without a schema change and deactivates removed ones', function () {
        config()->set('asset_categories.rainwater_tank', [
            'name' => 'Regenwaterput',
            'fields' => ['volume_l' => ['label' => 'Inhoud', 'type' => 'integer', 'unit' => 'liter', 'required' => true]],
        ]);
        $config = config('asset_categories');
        unset($config['security_system']);
        config()->set('asset_categories', $config);

        app(AssetCategorySync::class)->sync();

        expect(AssetCategory::query()->where('slug', 'rainwater_tank')->sole()->fields()->sole()->is_required)->toBeTrue()
            ->and(AssetCategory::query()->where('slug', 'security_system')->sole()->is_active)->toBeFalse();
    });

    it('rejects an invalid category definition', function () {
        config()->set('asset_categories.broken', ['name' => 'Kapot', 'fields' => ['x' => ['label' => 'X', 'type' => 'select']]]);

        app(AssetCategorySync::class)->sync();
    })->throws(InvalidArgumentException::class);
});

describe('managing installations', function () {
    it('lets an owner add an installation with typed category fields, with audit', function () {
        $this->actingAs($this->owner)->post($this->url, assetInput($this->heatPump, [
            'field_values' => ['heat_pump_type' => 'Lucht-water', 'power_kw' => '8.5', 'refrigerant' => ' R32 ', 'unknown' => 'weg'],
        ]))->assertRedirect();

        $asset = Asset::query()->sole();
        expect($asset->property_id)->toBe($this->property->id)
            ->and(collect($asset->field_values)->sortKeys()->all())->toBe(['heat_pump_type' => 'Lucht-water', 'power_kw' => 8.5, 'refrigerant' => 'R32'])
            ->and($asset->installation_date->toDateString())->toBe('2024-05-01')
            ->and($asset->created_by_organization_id)->toBeNull()
            ->and(AuditLog::query()->where('event', AuditEvent::ASSET_CREATED)->count())->toBe(1);

        $this->actingAs($this->owner)->get("{$this->url}/{$asset->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Assets/Show')
                ->where('asset.categoryName', 'Warmtepomp')
                ->where('asset.fields.1', ['label' => 'Vermogen', 'value' => '8,5 kW'])
                ->where('asset.hasValidWarranty', true)
                ->where('can.update', true));
    });

    it('lists several installations on the property page', function () {
        Asset::factory()->count(2)->for($this->property)->create();
        Asset::factory()->for($this->property)->archived()->create();

        $this->actingAs($this->owner)->get("/properties/{$this->property->id}")->assertInertia(fn (Assert $page) => $page
            ->has('assets', 3)
            ->where('assets.2.isArchived', true)
            ->where('can.createAsset', true));
    });

    it('validates the installation and its category fields', function (array $input, string $field) {
        $this->actingAs($this->owner)->post($this->url, assetInput($this->heatPump, $input))->assertSessionHasErrors($field);

        expect(Asset::query()->count())->toBe(0);
    })->with([
        'missing name' => [['name' => ''], 'name'],
        'unknown category' => [['asset_category_id' => '00000000-0000-4000-8000-000000000000'], 'asset_category_id'],
        'installation in the future' => [['installation_date' => now()->addDay()->toDateString()], 'installation_date'],
        'warranty before installation' => [['warranty_until' => '2024-04-30'], 'warranty_until'],
        'unknown status' => [['status' => 'broken'], 'status'],
        'option not in list' => [['field_values' => ['heat_pump_type' => 'Kernfusie']], 'field_values.heat_pump_type'],
        'not a number' => [['field_values' => ['power_kw' => 'veel']], 'field_values.power_kw'],
        'below minimum' => [['field_values' => ['power_kw' => '0']], 'field_values.power_kw'],
        'too many decimals' => [['field_values' => ['power_kw' => '8.555']], 'field_values.power_kw'],
    ]);

    it('enforces required category fields', function () {
        config()->set('asset_categories.rainwater_tank', [
            'name' => 'Regenwaterput',
            'fields' => ['volume_l' => ['label' => 'Inhoud', 'type' => 'integer', 'required' => true]],
        ]);
        app(AssetCategorySync::class)->sync();
        $tank = AssetCategory::query()->where('slug', 'rainwater_tank')->sole();

        $this->actingAs($this->owner)->post($this->url, assetInput($tank, ['field_values' => []]))->assertSessionHasErrors('field_values.volume_l');
    });

    it('does not offer an inactive category for new installations but keeps it for existing ones', function () {
        $boiler = AssetCategory::query()->where('slug', 'boiler')->sole();
        $asset = Asset::factory()->for($this->property)->create(['asset_category_id' => $boiler->id]);
        $boiler->forceFill(['is_active' => false])->save();

        $this->actingAs($this->owner)->post($this->url, assetInput($boiler, ['field_values' => []]))->assertSessionHasErrors('asset_category_id');
        $this->actingAs($this->owner)->put("{$this->url}/{$asset->id}", assetInput($boiler, ['field_values' => []]))->assertSessionHasNoErrors();
    });

    it('updates an installation, drops values of a previous category and logs only field names', function () {
        $asset = Asset::factory()->for($this->property)->create([
            'asset_category_id' => $this->heatPump->id,
            'field_values' => ['power_kw' => 8.5],
        ]);
        $charger = AssetCategory::query()->where('slug', 'ev_charger')->sole();

        $this->actingAs($this->owner)->put("{$this->url}/{$asset->id}", assetInput($charger, [
            'serial_number' => 'GEHEIM-123',
            'status' => 'out_of_service',
            'field_values' => ['charge_points' => '2', 'smart_charging' => '1'],
        ]))->assertRedirect("{$this->url}/{$asset->id}");

        $asset->refresh();
        $log = AuditLog::query()->where('event', AuditEvent::ASSET_UPDATED)->sole();
        expect($asset->asset_category_id)->toBe($charger->id)
            ->and($asset->status)->toBe(AssetStatus::OutOfService)
            ->and(collect($asset->field_values)->sortKeys()->all())->toBe(['charge_points' => 2, 'smart_charging' => true])
            ->and($log->metadata['fields'])->toContain('serial_number')
            ->and(json_encode($log->metadata))->not->toContain('GEHEIM');
    });

    it('archives and restores an installation, keeping its status; archived is read only', function () {
        $asset = Asset::factory()->for($this->property)->create(['status' => 'out_of_service']);
        $url = "{$this->url}/{$asset->id}";

        $this->actingAs($this->owner)->post("{$url}/archive")->assertRedirect($url);
        expect($asset->fresh()->isArchived())->toBeTrue();

        $this->actingAs($this->owner)->put($url, assetInput($this->heatPump))->assertForbidden();
        $this->actingAs($this->owner)->get("{$url}/edit")->assertForbidden();
        $this->actingAs($this->owner)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.restore', true)->where('can.update', false));

        $this->actingAs($this->owner)->post("{$url}/restore")->assertRedirect($url);
        expect($asset->fresh()->isArchived())->toBeFalse()
            ->and($asset->fresh()->status)->toBe(AssetStatus::OutOfService)
            ->and(AuditLog::query()->whereIn('event', [AuditEvent::ASSET_ARCHIVED, AuditEvent::ASSET_RESTORED])->count())->toBe(2);
    });

    it('makes installations read only when the property is archived', function () {
        $asset = Asset::factory()->for($this->property)->create();
        $this->actingAs($this->owner)->post("/properties/{$this->property->id}/archive");

        $this->actingAs($this->owner)->get("{$this->url}/{$asset->id}")->assertOk();
        $this->actingAs($this->owner)->post($this->url, assetInput($this->heatPump))->assertForbidden();
        $this->actingAs($this->owner)->put("{$this->url}/{$asset->id}", assetInput($this->heatPump))->assertForbidden();
        $this->actingAs($this->owner)->post("{$this->url}/{$asset->id}/archive")->assertForbidden();
    });
});

describe('access', function () {
    beforeEach(function () {
        $this->asset = Asset::factory()->for($this->property)->create(['serial_number' => 'SN-ZICHTBAAR']);
        $this->assetUrl = "{$this->url}/{$this->asset->id}";
        $this->company = Organization::factory()->create();
    });

    it('lets an organization with an edit grant add and change installations, recorded for history', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($manager)->post($this->url, assetInput($this->heatPump))->assertRedirect();
        $this->actingAs($manager)->put($this->assetUrl, assetInput($this->heatPump))->assertRedirect();

        $created = Asset::query()->where('name', 'Warmtepomp keuken')->whereKeyNot($this->asset->id)->sole();
        expect($created->created_by_organization_id)->toBe($this->company->id)
            ->and(AuditLog::query()->where('event', AuditEvent::ASSET_CREATED)->sole()->organization_id)->toBe($this->company->id);
    });

    it('lets members and organizations with a view grant only read', function (string $who) {
        if ($who === 'member') {
            $user = User::factory()->create();
            PropertyMembership::factory()->for($this->property)->for($user)->create();
        } else {
            $user = memberOf($this->company, $who === 'viewer role' ? OrganizationRole::Viewer : OrganizationRole::Manager);
            shareWith($this->property, $this->company, $who === 'viewer role' ? AccessPermission::Edit : AccessPermission::View);
        }

        $this->actingAs($user)->get($this->assetUrl)->assertOk()->assertInertia(fn (Assert $page) => $page->where('can.update', false));
        $this->actingAs($user)->get("{$this->url}/create")->assertForbidden();
        $this->actingAs($user)->post($this->url, assetInput($this->heatPump))->assertForbidden();
        $this->actingAs($user)->put($this->assetUrl, assetInput($this->heatPump))->assertForbidden();
        $this->actingAs($user)->post("{$this->assetUrl}/archive")->assertForbidden();
    })->with(['member', 'view grant', 'viewer role']);

    it('gives technicians, other organizations and strangers a 404', function (string $who) {
        $user = match ($who) {
            'technician' => memberOf($this->company, OrganizationRole::Technician),
            'other organization' => memberOf(Organization::factory()->create(), OrganizationRole::Owner),
            'stranger' => User::factory()->create(),
        };
        shareWith($this->property, $this->company, AccessPermission::Edit);

        $this->actingAs($user)->get($this->assetUrl)->assertNotFound();
        $this->actingAs($user)->get("{$this->url}/create")->assertNotFound();
        $this->actingAs($user)->post($this->url, assetInput($this->heatPump))->assertNotFound();
        $this->actingAs($user)->put($this->assetUrl, assetInput($this->heatPump))->assertNotFound();
        $this->actingAs($user)->post("{$this->assetUrl}/archive")->assertNotFound();

        expect(Asset::query()->count())->toBe(1);
    })->with(['technician', 'other organization', 'stranger']);

    it('returns 404 for an installation requested through another property', function () {
        [$otherProperty] = propertyWithOwner($this->owner);

        $this->actingAs($this->owner)->get("/properties/{$otherProperty->id}/assets/{$this->asset->id}")->assertNotFound();
        $this->actingAs($this->owner)->put("/properties/{$otherProperty->id}/assets/{$this->asset->id}", assetInput($this->heatPump))->assertNotFound();
    });

    it('stops access to installations on the next request after the grant is revoked', function () {
        $manager = memberOf($this->company, OrganizationRole::Manager);
        $grant = shareWith($this->property, $this->company, AccessPermission::Edit);
        $this->actingAs($manager)->get($this->assetUrl)->assertOk();

        $this->actingAs($this->owner)->delete("/properties/{$this->property->id}/access-grants/{$grant->id}");

        $this->actingAs($manager)->get($this->assetUrl)->assertNotFound();
        $this->actingAs($manager)->put($this->assetUrl, assetInput($this->heatPump))->assertNotFound();
    });

    it('cannot move an installation to another property or set its organization through input', function () {
        [$otherProperty] = propertyWithOwner($this->owner);

        $this->actingAs($this->owner)->put($this->assetUrl, assetInput($this->heatPump, [
            'property_id' => $otherProperty->id,
            'created_by_organization_id' => $this->company->id,
        ]));

        expect($this->asset->fresh()->property_id)->toBe($this->property->id)
            ->and($this->asset->fresh()->created_by_organization_id)->toBeNull();
    });
});
