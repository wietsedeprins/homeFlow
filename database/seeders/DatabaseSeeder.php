<?php

namespace Database\Seeders;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Seeder;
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

        OrganizationMember::factory()->for($installer)->for($owner)->role(OrganizationRole::Owner)->create();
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
    }
}
