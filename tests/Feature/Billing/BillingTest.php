<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Billing\Actions\ExportOrganizationData;
use App\Domain\Billing\Enums\BillingState;
use App\Domain\Billing\Enums\PlanLimit;
use App\Domain\Billing\Enums\SubscriptionStatus;
use App\Domain\Billing\Gateways\FakeGateway;
use App\Domain\Billing\Gateways\MollieGateway;
use App\Domain\Billing\Gateways\PaymentGateway;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\Property;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Audit\AuditEvent;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 10: plans, limits, trial, checkout, webhooks, grace, cancellation, export (ADR 0014).
 */

beforeEach(function () {
    Notification::fake();
    Storage::fake('documents');
    $this->travelTo(Carbon::parse('2026-03-10 10:00:00'));
    $this->company = Organization::factory()->create(['name' => 'Testinstallaties', 'slug' => 'testinstallaties']);
    $this->owner = memberOf($this->company, OrganizationRole::Owner);
    $this->manager = memberOf($this->company, OrganizationRole::Manager);
    $this->technician = memberOf($this->company, OrganizationRole::Technician);
    [$this->property, $this->homeowner] = propertyWithOwner();
    $this->grant = shareWith($this->property, $this->company, AccessPermission::Edit);
});

function subscriptionOf(Organization $organization): Subscription
{
    test()->actingAs(test()->owner)->get('/dashboard'); // creates the trial when missing

    return Subscription::query()->where('organization_id', $organization->id)->sole();
}

function setLimit(string $planKey, string $key, ?int $value): void
{
    $plan = Plan::query()->where('key', $planKey)->sole();
    PlanFeature::query()->where('plan_id', $plan->id)->where('key', $key)->update(['limit_value' => $value]);
}

function billingPropertyInput(array $overrides = []): array
{
    return [
        'name' => 'Klantwoning', 'property_type' => 'house', 'street' => 'Teststraat', 'house_number' => '1',
        'postal_code' => '9000', 'city' => 'Testgem', 'country_code' => 'BE', 'register_as' => 'organization',
        ...$overrides,
    ];
}

/** Pays the Starter plan monthly through the fake checkout, as a browser would. */
function payStarter(): Subscription
{
    test()->actingAs(test()->owner)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month'])
        ->assertRedirectContains('/billing/fake-checkout/');
    $payment = Payment::query()->where('sequence_type', 'first')->latest('id')->firstOrFail();

    test()->actingAs(test()->owner)->post("/billing/fake-checkout/{$payment->provider_payment_id}", ['status' => 'paid'])
        ->assertRedirect(route('organization.billing.return', $payment->id));
    test()->actingAs(test()->owner)->get(route('organization.billing.return', $payment->id))
        ->assertRedirect('/organization/billing')
        ->assertSessionHas('success', 'Bedankt! Je abonnement is actief.');

    return subscriptionOf(test()->company)->refresh();
}

function renewal(Subscription $subscription, bool $paid): string
{
    return app(FakeGateway::class)->renewal(
        (string) $subscription->provider_customer_id,
        (string) $subscription->provider_subscription_id,
        2900,
        'EUR',
        $paid,
    );
}

describe('plans and trial', function () {
    it('seeds configurable Starter and Pro plans with their limits', function () {
        $starter = Plan::query()->with('features')->where('key', 'starter')->sole();
        $pro = Plan::query()->with('features')->where('key', 'pro')->sole();

        expect($starter->monthly_price_cents)->toBe(2900)
            ->and($starter->limit(PlanLimit::Members))->toBe(3)
            ->and($starter->limit(PlanLimit::Properties))->toBe(100)
            ->and($pro->limit(PlanLimit::Members))->toBe(15)
            ->and($pro->limit(PlanLimit::StorageBytes))->toBe(100 * 1024 ** 3);
    });

    it('starts a new organization with a 14 day trial', function () {
        $founder = User::factory()->create();
        $this->actingAs($founder)->post('/organizations', ['name' => 'Nieuw Bedrijf'])->assertRedirect();
        $organization = Organization::query()->where('name', 'Nieuw Bedrijf')->sole();
        $subscription = Subscription::query()->where('organization_id', $organization->id)->sole();

        expect($subscription->status)->toBe(SubscriptionStatus::Trialing)
            ->and($subscription->trial_ends_at->toDateString())->toBe('2026-03-24')
            ->and($subscription->state())->toBe(BillingState::Trial);
    });

    it('turns read-only after the trial: the company sees but cannot change anything', function () {
        subscriptionOf($this->company);
        $this->travelTo(Carbon::parse('2026-03-25 10:00:00'));

        $this->actingAs($this->manager)->get('/properties/'.$this->property->id)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can.update', false)->where('can.createAsset', false)
                ->where('can.createWorkOrder', false)
                ->where('currentOrganization.billing.readOnly', true));
        $this->actingAs($this->manager)->put('/properties/'.$this->property->id, billingPropertyInput())->assertForbidden();
        $this->actingAs($this->manager)->post('/customers', ['customer_type' => 'private', 'display_name' => 'Klant'])->assertForbidden();
        $this->actingAs($this->manager)->post('/properties', billingPropertyInput())->assertForbidden();
        $this->actingAs($this->manager)->post("/properties/{$this->property->id}/work-orders", ['title' => 'Test', 'priority' => 'normal'])->assertForbidden();
        $this->actingAs($this->owner)->post('/organization/invitations', ['email' => 'nieuw@example.test', 'role' => 'viewer'])
            ->assertSessionHasErrors('billing');

        expect(Customer::query()->count())->toBe(0)
            ->and(Property::query()->count())->toBe(1)
            ->and(OrganizationInvitation::query()->count())->toBe(0);

        // The owner of the property (Home) is never limited by a company's subscription.
        $this->actingAs($this->homeowner)->put('/properties/'.$this->property->id, billingPropertyInput(['name' => 'Ons huis']))
            ->assertSessionHasNoErrors();
        expect($this->property->refresh()->name)->toBe('Ons huis');

        // Billing and export stay available.
        $this->actingAs($this->owner)->get('/organization/billing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('subscription.state', 'read_only'));
        $this->actingAs($this->owner)->get('/organization/billing/export')->assertOk();
    });

    it('stops an assigned technician from working while read-only', function () {
        $workOrder = WorkOrder::factory()->for($this->property)->for($this->company)->create(['assigned_to_user_id' => $this->technician->id]);
        subscriptionOf($this->company);

        $this->travelTo(Carbon::parse('2026-03-25 10:00:00'));
        $this->actingAs($this->technician)->get("/work-orders/{$workOrder->id}")->assertOk();
        $this->actingAs($this->technician)->post("/work-orders/{$workOrder->id}/start")->assertForbidden();
    });
});

describe('limits', function () {
    it('counts members and open invitations against the plan', function () {
        // Owner, manager and technician: the Starter limit of 3 is reached.
        $this->actingAs($this->owner)->post('/organization/invitations', ['email' => 'vierde@example.test', 'role' => 'viewer'])
            ->assertSessionHasErrors(['billing' => 'Je abonnement laat geen extra medewerkers toe. Kies een groter abonnement of verwijder eerst iemand.']);

        setLimit('starter', 'members', 4);
        $this->actingAs($this->owner)->post('/organization/invitations', ['email' => 'vierde@example.test', 'role' => 'viewer'])
            ->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/organization/invitations', ['email' => 'vijfde@example.test', 'role' => 'viewer'])
            ->assertSessionHasErrors('billing');
    });

    it('refuses accepting a member invitation when the plan no longer has room', function () {
        setLimit('starter', 'members', 4);
        $this->actingAs($this->owner)->post('/organization/invitations', ['email' => 'vierde@example.test', 'role' => 'viewer']);
        $token = sentInvitationToken('vierde@example.test');
        setLimit('starter', 'members', 3);

        $invitee = User::factory()->create(['email' => 'vierde@example.test']);
        $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertSessionHasErrors('billing');
        expect($invitee->memberships()->count())->toBe(0);
    });

    it('limits the properties a company registers or accepts', function () {
        setLimit('starter', 'properties', 1);

        $this->actingAs($this->manager)->post('/properties', billingPropertyInput())
            ->assertSessionHasErrors(['billing' => 'Je abonnement laat geen extra woningen toe. Kies een groter abonnement.']);
        expect(Property::query()->count())->toBe(1);

        setLimit('starter', 'properties', 2);
        $this->actingAs($this->manager)->post('/properties', billingPropertyInput())->assertSessionHasNoErrors();
        expect(Property::query()->count())->toBe(2);
    });

    it('limits the storage of documents a company uploads, not of the owner', function () {
        setLimit('starter', 'storage_bytes', 20);
        $file = fn () => UploadedFile::fake()->createWithContent('rapport.pdf', "%PDF-1.4\n".str_repeat('x', 40)."\n%%EOF\n");
        $input = fn () => ['file' => $file(), 'title' => 'Rapport', 'document_type' => 'invoice', 'visibility' => 'all'];

        $this->actingAs($this->manager)->post("/properties/{$this->property->id}/documents", $input())
            ->assertSessionHasErrors('billing');
        expect(Storage::disk('documents')->allFiles())->toBe([]);

        $this->actingAs($this->homeowner)->post("/properties/{$this->property->id}/documents", $input())
            ->assertSessionHasNoErrors();
    });
});

describe('checkout and webhooks', function () {
    it('lets only owners and admins see and manage the subscription', function () {
        foreach ([$this->manager, $this->technician] as $user) {
            $this->actingAs($user)->get('/organization/billing')->assertForbidden();
            $this->actingAs($user)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month'])->assertForbidden();
            $this->actingAs($user)->post('/organization/billing/cancel')->assertForbidden();
            $this->actingAs($user)->get('/organization/billing/export')->assertForbidden();
        }

        $this->actingAs($this->owner)->get('/organization/billing')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Organizations/Billing')
                ->where('subscription.state', 'trial')
                ->has('plans', 2)
                ->where('usage.0.used', 3)
                ->where('usage.0.limit', 3));
    });

    it('activates the subscription only after the provider confirms the payment, with audit', function () {
        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month']);
        $payment = Payment::query()->sole();

        // Coming back without paying changes nothing.
        $this->actingAs($this->owner)->get(route('organization.billing.return', $payment->id))
            ->assertSessionHas('success', fn ($message) => str_contains($message, 'wachten'));
        expect(subscriptionOf($this->company)->status)->toBe(SubscriptionStatus::Trialing);

        $subscription = payStarter();

        expect($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->current_period_ends_at->toDateString())->toBe('2026-04-10')
            ->and($subscription->provider_subscription_id)->toStartWith('sub_fake_')
            ->and($subscription->provider_mandate_id)->toStartWith('mdt_fake_')
            ->and($subscription->state())->toBe(BillingState::Active)
            ->and(AuditLog::query()->where('event', AuditEvent::BILLING_SUBSCRIPTION_ACTIVATED)->count())->toBe(1);
    });

    it('does not activate on a failed checkout', function () {
        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'pro', 'interval' => 'year']);
        $payment = Payment::query()->sole();
        $this->actingAs($this->owner)->post("/billing/fake-checkout/{$payment->provider_payment_id}", ['status' => 'failed']);

        $this->actingAs($this->owner)->get(route('organization.billing.return', $payment->id))->assertSessionHas('error');
        expect($payment->refresh()->status)->toBe('failed')
            ->and(subscriptionOf($this->company)->status)->toBe(SubscriptionStatus::Trialing);
    });

    it('does not show another organization its payment', function () {
        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month']);
        $payment = Payment::query()->sole();
        $other = Organization::factory()->create();
        $otherOwner = memberOf($other, OrganizationRole::Owner);

        $this->actingAs($otherOwner)->get(route('organization.billing.return', $payment->id))->assertNotFound();
    });

    it('processes a webhook once: duplicates and retries change nothing', function () {
        $subscription = payStarter();
        $id = renewal($subscription, paid: true);

        $this->post('/webhooks/mollie', ['id' => $id])->assertOk();
        $this->post('/webhooks/mollie', ['id' => $id])->assertOk();
        $this->post('/webhooks/mollie', ['id' => $id])->assertOk();

        expect($subscription->refresh()->current_period_ends_at->toDateString())->toBe('2026-05-10')
            ->and(Payment::query()->where('sequence_type', 'recurring')->count())->toBe(1)
            ->and(AuditLog::query()->where('event', AuditEvent::BILLING_SUBSCRIPTION_RENEWED)->count())->toBe(1);
    });

    it('ignores unknown, malformed and foreign webhook ids', function () {
        $subscription = payStarter();
        $before = $subscription->current_period_ends_at;

        $this->post('/webhooks/mollie', ['id' => 'tr_onbekend123'])->assertOk();
        $this->post('/webhooks/mollie', ['id' => "'; drop table payments; --"])->assertOk();
        $this->post('/webhooks/mollie')->assertOk();

        // A paid renewal of somebody else's customer for our subscription id.
        $foreign = app(FakeGateway::class)->renewal('cst_fake_iemandanders', (string) $subscription->provider_subscription_id, 2900, 'EUR', true);
        $this->post('/webhooks/mollie', ['id' => $foreign])->assertOk();

        expect($subscription->refresh()->current_period_ends_at->equalTo($before))->toBeTrue()
            ->and(DB::table('billing_events')->count())->toBe(1);
    });

    it('gives a grace period after a failed renewal, then read-only, and recovers on payment', function () {
        $subscription = payStarter();
        $this->travelTo(Carbon::parse('2026-04-10 09:00:00'));
        $this->post('/webhooks/mollie', ['id' => renewal($subscription, paid: false)])->assertOk();

        $subscription->refresh();
        expect($subscription->status)->toBe(SubscriptionStatus::PastDue)
            ->and($subscription->grace_ends_at->toDateString())->toBe('2026-04-17')
            ->and($subscription->state())->toBe(BillingState::Grace)
            ->and(AuditLog::query()->where('event', AuditEvent::BILLING_PAYMENT_FAILED)->count())->toBe(1);
        $this->actingAs($this->manager)->post('/customers', ['customer_type' => 'private', 'display_name' => 'Klant'])->assertRedirect();

        $this->travelTo(Carbon::parse('2026-04-18 09:00:00'));
        expect($subscription->refresh()->state())->toBe(BillingState::ReadOnly);
        $this->actingAs($this->manager)->post('/customers', ['customer_type' => 'private', 'display_name' => 'Klant 2'])->assertForbidden();

        $this->post('/webhooks/mollie', ['id' => renewal($subscription, paid: true)])->assertOk();
        $subscription->refresh();
        expect($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->grace_ends_at)->toBeNull()
            ->and($subscription->current_period_ends_at->toDateString())->toBe('2026-05-10');
    });

    it('lets the owner pay again during the grace period, replacing the provider subscription', function () {
        $subscription = payStarter();
        $oldProviderSubscription = $subscription->provider_subscription_id;
        $this->travelTo(Carbon::parse('2026-04-10 09:00:00'));
        $this->post('/webhooks/mollie', ['id' => renewal($subscription, paid: false)]);

        $this->actingAs($this->owner)->get('/organization/billing')
            ->assertInertia(fn (Assert $page) => $page->where('can.checkout', true)->where('can.changePlan', false));
        $this->actingAs($this->owner)->post('/organization/billing/plan', ['plan' => 'pro'])->assertSessionHasErrors('plan');

        $subscription = payStarter();
        expect($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->grace_ends_at)->toBeNull()
            ->and($subscription->provider_subscription_id)->not->toBe($oldProviderSubscription)
            ->and($subscription->current_period_ends_at->toDateString())->toBe('2026-05-10');
    });

    it('allows a few days for a late renewal before going read-only', function () {
        payStarter();
        $this->travelTo(Carbon::parse('2026-04-12 10:00:00'));
        expect(subscriptionOf($this->company)->state())->toBe(BillingState::Grace);
        $this->travelTo(Carbon::parse('2026-04-18 10:00:00'));
        expect(subscriptionOf($this->company)->state())->toBe(BillingState::ReadOnly);
    });
});

describe('plan changes and cancellation', function () {
    it('cancels at the end of the paid period, with audit', function () {
        payStarter();
        $this->actingAs($this->owner)->post('/organization/billing/cancel')->assertSessionHasNoErrors();

        $subscription = subscriptionOf($this->company);
        expect($subscription->status)->toBe(SubscriptionStatus::Cancelled)
            ->and($subscription->state())->toBe(BillingState::Cancelling)
            ->and(AuditLog::query()->where('event', AuditEvent::BILLING_SUBSCRIPTION_CANCELLED)->count())->toBe(1);
        $this->actingAs($this->owner)->post('/organization/billing/cancel')->assertSessionHasErrors('plan');

        $this->travelTo(Carbon::parse('2026-04-11 10:00:00'));
        expect($subscription->refresh()->state())->toBe(BillingState::ReadOnly);
        $this->actingAs($this->owner)->get('/organization/billing/export')->assertOk();
    });

    it('upgrades at once and refuses a downgrade that does not fit', function () {
        payStarter();
        $this->actingAs($this->owner)->post('/organization/billing/plan', ['plan' => 'pro'])->assertSessionHasNoErrors();
        expect(subscriptionOf($this->company)->plan->key)->toBe('pro');

        setLimit('pro', 'members', 10);
        setLimit('starter', 'members', 2);
        $this->actingAs($this->owner)->post('/organization/billing/plan', ['plan' => 'starter'])
            ->assertSessionHasErrors(['plan']);
        expect(subscriptionOf($this->company)->plan->key)->toBe('pro')
            ->and(AuditLog::query()->where('event', AuditEvent::BILLING_PLAN_CHANGED)->count())->toBe(1);
    });

    it('refuses a second checkout while a subscription runs, and a plan change during the trial', function () {
        $this->actingAs($this->owner)->post('/organization/billing/plan', ['plan' => 'pro'])->assertSessionHasErrors('plan');
        payStarter();
        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'pro', 'interval' => 'month'])
            ->assertSessionHasErrors('plan');
    });
});

describe('Mollie', function () {
    beforeEach(function () {
        config(['homeflow.billing.driver' => 'mollie', 'services.mollie.key' => 'test_dummydummydummydummydummydu']);
        app()->forgetInstance(PaymentGateway::class);
    });

    it('creates the customer and the first payment with the API key, and redirects to Mollie', function () {
        Http::fake([
            'api.mollie.com/v2/customers' => Http::response(['id' => 'cst_test123'], 201),
            'api.mollie.com/v2/payments' => Http::response([
                'id' => 'tr_test123', 'status' => 'open', 'sequenceType' => 'first', 'customerId' => 'cst_test123',
                'amount' => ['currency' => 'EUR', 'value' => '29.00'],
                '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/test']],
            ], 201),
        ]);

        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month'])
            ->assertRedirect('https://www.mollie.com/checkout/test');

        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.mollie.com/v2/payments'
            && $request->hasHeader('Authorization', 'Bearer test_dummydummydummydummydummydu')
            && $request['amount'] === ['currency' => 'EUR', 'value' => '29.00']
            && $request['sequenceType'] === 'first'
            && $request['customerId'] === 'cst_test123'
            && str_ends_with($request['webhookUrl'], '/webhooks/mollie'));
        expect(Payment::query()->sole()->provider_payment_id)->toBe('tr_test123');
    });

    it('reads the status back from Mollie on a webhook and starts the Mollie subscription', function () {
        Http::fake([
            'api.mollie.com/v2/customers' => Http::response(['id' => 'cst_test123'], 201),
            'api.mollie.com/v2/payments' => Http::response([
                'id' => 'tr_test123', 'status' => 'open', 'customerId' => 'cst_test123',
                'amount' => ['currency' => 'EUR', 'value' => '29.00'], '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/test']],
            ], 201),
            'api.mollie.com/v2/payments/tr_test123' => Http::response([
                'id' => 'tr_test123', 'status' => 'paid', 'sequenceType' => 'first', 'customerId' => 'cst_test123',
                'mandateId' => 'mdt_test123', 'paidAt' => '2026-03-10T10:05:00+00:00', 'amount' => ['currency' => 'EUR', 'value' => '29.00'],
            ]),
            'api.mollie.com/v2/customers/cst_test123/subscriptions' => Http::response(['id' => 'sub_test123'], 201),
        ]);

        $this->actingAs($this->owner)->post('/organization/billing/checkout', ['plan' => 'starter', 'interval' => 'month']);
        // The webhook body only names the payment; status, amount and customer come from the API.
        $this->post('/webhooks/mollie', ['id' => 'tr_test123', 'status' => 'paid'])->assertOk();

        $subscription = subscriptionOf($this->company);
        expect($subscription->status)->toBe(SubscriptionStatus::Active)
            ->and($subscription->provider_subscription_id)->toBe('sub_test123');
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.mollie.com/v2/customers/cst_test123/subscriptions'
            && $request['interval'] === '1 month'
            && $request['startDate'] === '2026-04-10');
    });

    it('answers 503 so Mollie retries when the API is down, and changes nothing', function () {
        Http::fake(['api.mollie.com/*' => Http::response(['detail' => 'Down'], 500)]);

        $this->post('/webhooks/mollie', ['id' => 'tr_test123'])->assertStatus(503);
        expect(DB::table('billing_events')->count())->toBe(0);
    });

    it('formats amounts as Mollie expects', function () {
        expect(MollieGateway::amount(2900, 'EUR'))->toBe(['currency' => 'EUR', 'value' => '29.00'])
            ->and(MollieGateway::amount(79005, 'EUR'))->toBe(['currency' => 'EUR', 'value' => '790.05']);
    });
});

describe('export', function () {
    it('exports only the organization\'s own data, safe for spreadsheets, with audit', function () {
        Customer::factory()->for($this->company)->create(['display_name' => '=HYPERLINK("http://example.test")']);
        $other = Organization::factory()->create();
        Customer::factory()->for($other)->create(['display_name' => 'Klant van een ander']);
        [$foreignProperty] = propertyWithOwner();
        shareWith($foreignProperty, $other);

        $response = $this->actingAs($this->owner)->get('/organization/billing/export')->assertOk();
        expect($response->headers->get('content-disposition'))->toContain('homeflow-export-testinstallaties-2026-03-10.zip');

        $zip = new ZipArchive;
        $zip->open($response->baseResponse->getFile()->getPathname());
        $customers = (string) $zip->getFromName('klanten.csv');
        $properties = (string) $zip->getFromName('woningen.csv');

        expect($customers)->toContain("'=HYPERLINK")->not->toContain('Klant van een ander')
            ->and($properties)->toContain($this->property->name)->not->toContain($foreignProperty->name)
            ->and($zip->getFromName('installaties.csv'))->not->toBeFalse()
            ->and($zip->getFromName('werkorders.csv'))->not->toBeFalse();

        $audit = AuditLog::query()->where('event', AuditEvent::BILLING_EXPORT_DOWNLOADED)->sole();
        expect($audit->metadata)->toMatchArray(['customers' => 1, 'properties' => 1])
            ->and(json_encode($audit->metadata))->not->toContain('HYPERLINK');
    });

    it('escapes formula characters in CSV cells', function () {
        $csv = ExportOrganizationData::csv(['A'], [['=1+1'], ['+31'], ['-2'], ['@x'], ['gewoon']]);

        expect($csv)->toContain("'=1+1")->toContain("'+31")->toContain("'-2")->toContain("'@x")->toContain("gewoon\n");
    });
});
