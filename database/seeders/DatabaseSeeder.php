<?php

namespace Database\Seeders;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Actions\CreateOrganizationProperty;
use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic demo data for local development and manual testing only.
 * All accounts use the password "password". Never run outside local/testing.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The demo seeder may only run in the local or testing environment.');
        }

        $owner = User::factory()->create(['name' => 'Olivia Eigenaar', 'email' => 'eigenaar@homeflow.test']);
        $technician = User::factory()->create(['name' => 'Tom Technicus', 'email' => 'technicus@homeflow.test']);
        $otherOwner = User::factory()->create(['name' => 'Ander Bedrijf', 'email' => 'ander@homeflow.test']);
        $homeowner = User::factory()->create(['name' => 'Henk Home', 'email' => 'home@homeflow.test']);
        $family = User::factory()->create(['name' => 'Fien Familie', 'email' => 'familie@homeflow.test']);

        $installer = Organization::factory()->create([
            'name' => 'Demo Installaties',
            'slug' => 'demo-installaties',
            'created_by' => $owner->id,
        ]);
        $competitor = Organization::factory()->create([
            'name' => 'Ander Installatiebedrijf',
            'slug' => 'ander-installatiebedrijf',
            'created_by' => $otherOwner->id,
        ]);

        $installerOwnerMembership = OrganizationMember::factory()->for($installer)->for($owner)->role(OrganizationRole::Owner)->create();
        OrganizationMember::factory()->for($installer)->for($technician)->role(OrganizationRole::Technician)->create();
        OrganizationMember::factory()->for($competitor)->for($otherOwner)->role(OrganizationRole::Owner)->create();

        // Henk owns two properties (fictitious addresses). Only the first is shared with
        // Demo Installaties; Fien is a family member of the first.
        $house = Property::factory()->create([
            'name' => 'Ons huis',
            'street' => 'Teststraat',
            'house_number' => '1',
            'postal_code' => '9000',
            'city' => 'Testgem',
            'created_by_user_id' => $homeowner->id,
        ]);
        $holidayHome = Property::factory()->create([
            'name' => 'Vakantiewoning',
            'street' => 'Voorbeeldlaan',
            'house_number' => '12',
            'unit' => '3',
            'postal_code' => '8400',
            'city' => 'Voorbeeldstad',
            'created_by_user_id' => $homeowner->id,
        ]);

        PropertyOwnership::factory()->for($house)->for($homeowner)->create();
        PropertyOwnership::factory()->for($holidayHome)->for($homeowner)->create();
        PropertyMembership::factory()->for($house)->for($family)->role(PropertyRole::Family)->create();

        PropertyAccessGrant::factory()->for($house)->create([
            'grantee_organization_id' => $installer->id,
            'invited_email' => $owner->email,
            'granted_by_user_id' => $homeowner->id,
            'accepted_by_user_id' => $owner->id,
            'permission' => AccessPermission::Edit,
        ]);

        // Sprint 3: customers of Demo Installaties (fictitious), one linked to Henk's house, and a
        // new-build property registered by the company that has no owner yet.
        $henkAsCustomer = Customer::factory()->for($installer)->create([
            'display_name' => 'Henk Home',
            'email' => 'home@homeflow.test',
            'phone' => '+32 9 000 00 01',
            'created_by_user_id' => $owner->id,
        ]);
        $henkAsCustomer->properties()->attach($house->id, ['id' => (string) Str::uuid(), 'created_by_user_id' => $owner->id]);

        Customer::factory()->for($installer)->business()->create([
            'display_name' => 'Bea Beheer',
            'company_name' => 'Testkantoren BV',
            'vat_number' => 'BE0000000097',
            'email' => 'bea@testkantoren.example.test',
            'street' => 'Demoweg',
            'house_number' => '20',
            'postal_code' => '1000',
            'city' => 'Demodorp',
            'country_code' => 'BE',
            'created_by_user_id' => $owner->id,
        ]);

        $newBuildCustomer = Customer::factory()->for($installer)->create([
            'display_name' => 'Nina Nieuwbouw',
            'email' => 'nina@example.test',
            'created_by_user_id' => $owner->id,
        ]);

        $newBuild = app(CreateOrganizationProperty::class)->handle($installerOwnerMembership, [
            'name' => 'Nieuwbouw kavel 7',
            'property_type' => 'house',
            'construction_year' => (int) now()->year,
            'living_area_m2' => 160,
            'street' => 'Bouwlaan',
            'house_number' => '7',
            'unit' => null,
            'postal_code' => '9000',
            'city' => 'Testgem',
            'country_code' => 'BE',
        ], $newBuildCustomer);

        Customer::factory()->for($competitor)->create([
            'display_name' => 'Klant van Ander Installatiebedrijf',
            'created_by_user_id' => $otherOwner->id,
        ]);

        // Sprint 4: installations (fictitious serial numbers).
        $category = fn (string $slug): string => AssetCategory::query()->where('slug', $slug)->sole()->id;

        Asset::factory()->for($house)->create([
            'asset_category_id' => $category('heat_pump'),
            'name' => 'Warmtepomp',
            'brand' => 'Testmerk',
            'model' => 'HP-8',
            'serial_number' => 'DEMO-HP-0001',
            'installation_date' => '2023-04-12',
            'warranty_until' => now()->addYears(3)->toDateString(),
            'field_values' => ['heat_pump_type' => 'Lucht-water', 'power_kw' => 8.0, 'refrigerant' => 'R32'],
            'created_by_user_id' => $owner->id,
            'created_by_organization_id' => $installer->id,
        ]);
        Asset::factory()->for($house)->create([
            'asset_category_id' => $category('solar_panels'),
            'name' => 'Zonnepanelen',
            'brand' => 'Voorbeeld',
            'model' => 'SP-400',
            'serial_number' => null,
            'installation_date' => '2019-06-01',
            'warranty_until' => '2021-06-01',
            'field_values' => ['panel_count' => 12, 'peak_power_kwp' => 4.8, 'orientation' => 'Zuid'],
            'created_by_user_id' => $homeowner->id,
        ]);
        Asset::factory()->for($house)->archived()->create([
            'asset_category_id' => $category('boiler'),
            'name' => 'Oude gasketel (vervangen)',
            'brand' => 'Demo',
            'model' => 'K-24',
            'serial_number' => 'DEMO-K-0024',
            'status' => 'out_of_service',
            'field_values' => ['fuel' => 'Aardgas', 'power_kw' => 24.0, 'condensing' => false],
            'created_by_user_id' => $homeowner->id,
        ]);
        Asset::factory()->for($newBuild)->create([
            'asset_category_id' => $category('ev_charger'),
            'name' => 'Laadpaal oprit',
            'brand' => 'Testmerk',
            'model' => 'LP-11',
            'serial_number' => 'DEMO-LP-0011',
            'installation_date' => now()->subMonth()->toDateString(),
            'warranty_until' => now()->addYears(2)->toDateString(),
            'field_values' => ['power_kw' => 11.0, 'charge_points' => 1, 'smart_charging' => true],
            'created_by_user_id' => $owner->id,
            'created_by_organization_id' => $installer->id,
        ]);
    }
}
