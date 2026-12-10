<?php

namespace Database\Seeders;

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationMember;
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
        User::factory()->create(['name' => 'Henk Home', 'email' => 'home@homeflow.test']);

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
    }
}
