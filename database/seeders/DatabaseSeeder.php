<?php

namespace Database\Seeders;

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Billing\Entitlements;
use App\Domain\Billing\Enums\BillingInterval;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Documents\DocumentSettings;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Actions\CreateOrganizationProperty;
use App\Domain\Properties\Enums\PropertyRole;
use App\Domain\QrCodes\Actions\ManageQrCode;
use App\Domain\WorkOrders\Actions\ManageWorkOrder;
use App\Models\Asset;
use App\Models\AssetCategory;
use App\Models\AssetQrCode;
use App\Models\Customer;
use App\Models\Document;
use App\Models\MaintenancePlan;
use App\Models\MaintenanceTask;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Property;
use App\Models\PropertyAccessGrant;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Synthetic demo data for local development and manual testing only.
 * All accounts use the password "password". Never run outside local/testing.
 *
 * The two company owners must use two-factor authentication (ADR 0016). They get a fixed, public
 * test secret (UserFactory::TEST_TWO_FACTOR_SECRET) and the recovery codes "testcode-0001" and
 * "testcode-0002", so a fresh `make demo` keeps working with the same authenticator entry.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The demo seeder may only run in the local or testing environment.');
        }

        // The database is rebuilt, so files of earlier demo runs on the local documents disk are orphans.
        Storage::disk(DocumentSettings::disk())->deleteDirectory('');

        $owner = User::factory()->withTwoFactor()->create(['name' => 'Olivia Eigenaar', 'email' => 'eigenaar@homeflow.test']);
        $technician = User::factory()->create(['name' => 'Tom Technicus', 'email' => 'technicus@homeflow.test']);
        $otherOwner = User::factory()->withTwoFactor()->create(['name' => 'Ander Bedrijf', 'email' => 'ander@homeflow.test']);
        $homeowner = User::factory()->create(['name' => 'Henk Home', 'email' => 'home@homeflow.test']);
        $family = User::factory()->create(['name' => 'Fien Familie', 'email' => 'familie@homeflow.test']);
        $newBuildOwner = User::factory()->create(['name' => 'Nina Nieuwbouw', 'email' => 'nieuwbouw@homeflow.test']);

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

        // Sprint 10: Demo Installaties pays for Starter (fake provider); the other company is in
        // its trial.
        $this->paidSubscription($installer, $owner);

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

        // Sprint 9: Nina sees this owner invitation on her Home dashboard (no mail link needed).
        $ownerInvitation = new PropertyInvitation;
        $ownerInvitation->property_id = $newBuild->id;
        $ownerInvitation->email = $newBuildOwner->email;
        $ownerInvitation->role = PropertyRole::Owner;
        $ownerInvitation->token_hash = PropertyInvitation::hashToken(Str::random(64));
        $ownerInvitation->invited_by_user_id = $owner->id;
        $ownerInvitation->expires_at = now()->addHours(config()->integer('homeflow.invitations.expire_hours'));
        $ownerInvitation->save();

        Customer::factory()->for($competitor)->create([
            'display_name' => 'Klant van Ander Installatiebedrijf',
            'created_by_user_id' => $otherOwner->id,
        ]);

        // Sprint 4: installations (fictitious serial numbers).
        $category = fn (string $slug): string => AssetCategory::query()->where('slug', $slug)->sole()->id;

        $heatPump = Asset::factory()->for($house)->create([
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

        // Sprint 5: documents with fictitious content (written to the private documents disk).
        Document::factory()->for($house)->create([
            'asset_id' => $heatPump->id,
            'title' => 'Factuur installatie warmtepomp',
            'document_type' => 'invoice',
            'document_date' => '2023-04-12',
            'original_filename' => 'factuur-warmtepomp.pdf',
            'uploaded_by_user_id' => $owner->id,
            'uploaded_by_organization_id' => $installer->id,
        ]);
        Document::factory()->for($house)->create([
            'asset_id' => $heatPump->id,
            'title' => 'Handleiding warmtepomp',
            'document_type' => 'manual',
            'original_filename' => 'handleiding-hp8.pdf',
            'uploaded_by_user_id' => $owner->id,
            'uploaded_by_organization_id' => $installer->id,
        ]);
        Document::factory()->for($house)->photo()->create([
            'title' => 'Foto meterkast',
            'document_date' => now()->subMonths(2)->toDateString(),
            'original_filename' => 'meterkast.png',
            'uploaded_by_user_id' => $homeowner->id,
        ]);
        Document::factory()->for($house)->ownersOnly()->create([
            'title' => 'Aankoopakte (fictief)',
            'document_type' => 'contract',
            'document_date' => '2018-09-01',
            'original_filename' => 'aankoopakte.pdf',
            'uploaded_by_user_id' => $homeowner->id,
        ]);
        Document::factory()->for($house)->ownersOnly()->create([
            'title' => 'Offerte onderhoudscontract',
            'document_type' => 'quote',
            'original_filename' => 'offerte-onderhoud.pdf',
            'uploaded_by_user_id' => $owner->id,
            'uploaded_by_organization_id' => $installer->id,
        ]);
        Document::factory()->for($house)->archived()->create([
            'title' => 'Oude offerte gasketel',
            'document_type' => 'quote',
            'original_filename' => 'offerte-ketel.pdf',
            'uploaded_by_user_id' => $homeowner->id,
        ]);

        // Sprint 6: a QR code on the heat pump (random token; see the installation page).
        $token = ManageQrCode::newToken();
        $qr = new AssetQrCode;
        $qr->asset_id = $heatPump->id;
        $qr->property_id = $house->id;
        $qr->token_hash = AssetQrCode::hashToken($token);
        $qr->token_encrypted = $token;
        $qr->created_by_user_id = $owner->id;
        $qr->created_by_organization_id = $installer->id;
        $qr->save();

        // Sprint 7: maintenance. Frequencies are demo choices, not legal requirements.
        $service = $this->maintenancePlan($house, $homeowner, ['title' => 'Jaarlijks nazicht warmtepomp', 'interval_value' => 1, 'interval_unit' => 'year'], $heatPump->id, now()->addDays(10)->toDateString());
        $this->maintenanceTask($service, now()->subYear()->addDays(10)->toDateString(), [
            'status' => 'completed',
            'completed_on' => now()->subYear()->addDays(12)->toDateString(),
            'notes' => 'Filters gereinigd, drukken gecontroleerd.',
            'completed_by_user_id' => $owner->id,
            'completed_by_organization_id' => $installer->id,
        ]);
        $this->maintenanceTask($service, now()->addDays(10)->toDateString());

        $gutters = $this->maintenancePlan($house, $homeowner, ['title' => 'Dakgoten reinigen', 'interval_value' => 6, 'interval_unit' => 'month'], null, now()->subDays(9)->toDateString());
        $this->maintenanceTask($gutters, now()->subDays(9)->toDateString());

        // Sprint 8: work orders of Demo Installaties (which has an Edit grant on Ons huis).
        $workOrders = app(ManageWorkOrder::class);
        $workOrders->create($owner, $installer, $house, [
            'title' => 'Storing warmtepomp',
            'description' => 'Het toestel geeft foutcode E12 en schakelt af.',
            'priority' => 'high',
            'scheduled_on' => now()->addDays(2)->toDateString(),
        ], $heatPump->id, $technician->id);

        // Completed last month; set directly so seeding sends no e-mail to the owner.
        $done = $workOrders->create($owner, $installer, $house, [
            'title' => 'Dakgoot herstellen',
            'priority' => 'normal',
            'scheduled_on' => now()->subMonth()->toDateString(),
        ], null, $technician->id);
        $done->forceFill([
            'status' => 'completed',
            'started_at' => now()->subMonth(),
            'completed_at' => now()->subMonth()->addHours(2),
            'completed_by_user_id' => $technician->id,
            'report' => 'Lek aan de linker dakgoot gedicht.',
        ])->save();
    }

    private function paidSubscription(Organization $organization, User $payer): void
    {
        $subscription = app(Entitlements::class)->subscription($organization);
        $plan = Plan::query()->where('key', 'starter')->firstOrFail();
        $paidAt = now()->subDays(10);

        $subscription->status = SubscriptionStatus::Active;
        $subscription->plan_id = $plan->id;
        $subscription->interval = BillingInterval::Month;
        $subscription->current_period_ends_at = BillingInterval::Month->addTo($paidAt);
        $subscription->provider = 'fake';
        $subscription->provider_customer_id = 'cst_fake_demo';
        $subscription->provider_subscription_id = 'sub_fake_demo';
        $subscription->provider_mandate_id = 'mdt_fake_demo';
        $subscription->save();

        $payment = new Payment;
        $payment->organization_id = $organization->id;
        $payment->subscription_id = $subscription->id;
        $payment->plan_id = $plan->id;
        $payment->interval = BillingInterval::Month;
        $payment->provider = 'fake';
        $payment->provider_payment_id = 'tr_fake_demo_first';
        $payment->sequence_type = Payment::FIRST;
        $payment->amount_cents = $plan->monthly_price_cents ?? 0;
        $payment->currency = $plan->currency;
        $payment->status = 'paid';
        $payment->paid_at = $paidAt;
        $payment->created_by_user_id = $payer->id;
        $payment->save();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function maintenancePlan(Property $house, User $creator, array $attributes, ?string $assetId, string $nextDueOn): MaintenancePlan
    {
        $plan = new MaintenancePlan;
        $plan->forceFill($attributes)->forceFill([
            'property_id' => $house->id,
            'asset_id' => $assetId,
            'next_due_on' => $nextDueOn,
            'created_by_user_id' => $creator->id,
        ])->save();

        return $plan;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function maintenanceTask(MaintenancePlan $plan, string $dueOn, array $attributes = []): void
    {
        $task = new MaintenanceTask;
        $task->forceFill($attributes)->forceFill([
            'maintenance_plan_id' => $plan->id,
            'property_id' => $plan->property_id,
            'due_on' => $dueOn,
        ])->save();
    }
}
