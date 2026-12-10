<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Enums\PropertyRole;
use App\Models\Asset;
use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Organization;
use App\Models\Property;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\Audit\AuditEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sprint 9: Home portal — dashboard, invitations from the dashboard, tabbed property page (ADR 0013).
 */

beforeEach(function () {
    Storage::fake('documents');
    $this->travelTo(Carbon::parse('2026-03-10 10:00:00'));
    [$this->property, $this->owner] = propertyWithOwner();
    $this->property->forceFill(['name' => 'Ons huis'])->save();
    $this->member = User::factory()->create();
    PropertyMembership::factory()->for($this->property)->for($this->member)->create();
    $this->url = "/properties/{$this->property->id}";
});

function homeCard(User $user, int $index = 0): array
{
    $homes = test()->actingAs($user)->get('/dashboard')->assertOk()->viewData('page')['props']['homes'];

    return $homes[$index];
}

function invitationFor(string $email, array $attributes = []): PropertyInvitation
{
    return PropertyInvitation::factory()->for(test()->property)->create(['email' => $email, ...$attributes]);
}

describe('home dashboard', function () {
    it('shows one card per own property with counts, next maintenance and open work orders', function () {
        Asset::factory()->for($this->property)->create();
        Asset::factory()->for($this->property)->create(['archived_at' => now()]);
        Document::factory()->for($this->property)->create();
        $this->actingAs($this->owner)->post("{$this->url}/maintenance-plans", [
            'title' => 'Onderhoud ketel', 'interval_unit' => 'year', 'interval_value' => '1', 'due_on' => '2026-04-01',
        ])->assertSessionHasNoErrors();
        $company = Organization::factory()->create();
        WorkOrder::factory()->for($this->property)->for($company)->create();
        WorkOrder::factory()->for($this->property)->for($company)->create(['status' => 'cancelled', 'cancelled_at' => now()]);

        $this->actingAs($this->owner)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Dashboard')
                ->has('homes', 1)
                ->where('homes.0.name', 'Ons huis')
                ->where('homes.0.relation', 'Eigenaar')
                ->where('homes.0.assetCount', 1)
                ->where('homes.0.documentCount', 1)
                ->where('homes.0.openWorkOrderCount', 1)
                ->where('homes.0.overdueTaskCount', 0)
                ->where('homes.0.nextTask.title', 'Onderhoud ketel')
                ->where('homes.0.nextTask.isOverdue', false)
                ->has('invitations', 0));

        $this->travelTo(Carbon::parse('2026-04-05 10:00:00'));
        expect(homeCard($this->owner))->toMatchArray(['overdueTaskCount' => 1])
            ->and(homeCard($this->owner)['nextTask']['isOverdue'])->toBeTrue();
    });

    it('counts only the documents a member may see', function () {
        Document::factory()->for($this->property)->create();
        Document::factory()->for($this->property)->ownersOnly()->create();

        expect(homeCard($this->owner)['documentCount'])->toBe(2)
            ->and(homeCard($this->member)['documentCount'])->toBe(1)
            ->and(homeCard($this->member)['relation'])->not->toBe('Eigenaar')
            ->and(homeCard($this->member)['isOwner'])->toBeFalse();
    });

    it('shows nothing of other households or of properties a company can see', function () {
        [$other] = propertyWithOwner();
        $company = Organization::factory()->create();
        $employee = memberOf($company, OrganizationRole::Manager);
        shareWith($this->property, $company, AccessPermission::Edit);

        $this->actingAs($employee)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('homes', 0)->has('invitations', 0));

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('homes', 1)->where('homes.0.id', $this->property->id));

        expect(collect(test()->actingAs($this->owner)->get('/dashboard')->viewData('page')['props']['homes'])->pluck('id'))
            ->not->toContain($other->id);
    });

    it('drops a property from the dashboard as soon as access ends', function () {
        PropertyMembership::query()->where('user_id', $this->member->id)->update(['status' => 'removed', 'removed_at' => now()]);

        $this->actingAs($this->member)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('homes', 0));
        $this->actingAs($this->member)->get($this->url)->assertNotFound();
    });

    it('shows a consumer without an organization no organization data', function () {
        $this->actingAs($this->owner)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('currentOrganization', null)->where('organizations', []));
    });
});

describe('invitations on the dashboard', function () {
    it('lists open invitations for the verified e-mail address only, without the address', function () {
        $invitee = User::factory()->create(['email' => 'nieuw@example.test']);
        invitationFor('NIEUW@example.test', ['role' => PropertyRole::Owner, 'invited_by_user_id' => $this->owner->id]);
        invitationFor('iemand-anders@example.test');
        invitationFor('nieuw@example.test', ['expires_at' => now()->subHour(), 'property_id' => Property::factory()]);

        $this->actingAs($invitee)->get('/dashboard')->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('invitations', 1)
                ->where('invitations.0.propertyName', 'Ons huis')
                ->where('invitations.0.isOwnerInvitation', true)
                ->where('invitations.0.invitedBy', $this->owner->name)
                ->missing('invitations.0.email'));

        $unverified = User::factory()->unverified()->create(['email' => 'ongeverifieerd@example.test']);
        invitationFor('ongeverifieerd@example.test');
        $this->actingAs($unverified)->get('/dashboard')->assertRedirect();
    });

    it('accepts an invitation from the dashboard, with audit', function () {
        $invitee = User::factory()->create(['email' => 'nieuw@example.test']);
        $invitation = invitationFor('nieuw@example.test', ['role' => PropertyRole::Resident]);

        $this->actingAs($invitee)->post("/my-invitations/{$invitation->id}/accept")
            ->assertRedirect($this->url);

        expect($invitation->refresh()->accepted_by_user_id)->toBe($invitee->id)
            ->and(PropertyMembership::query()->where('user_id', $invitee->id)->sole()->role)->toBe(PropertyRole::Resident)
            ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_INVITATION_ACCEPTED)->count())->toBe(1);
        $this->actingAs($invitee)->get($this->url)->assertOk();
        $this->actingAs($invitee)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('homes', 1)->has('invitations', 0));
    });

    it('makes a member owner when they accept an owner invitation', function () {
        $invitation = invitationFor($this->member->email, ['role' => PropertyRole::Owner]);

        $this->actingAs($this->member)->post("/my-invitations/{$invitation->id}/accept")->assertRedirect($this->url);

        expect(PropertyOwnership::query()->where('user_id', $this->member->id)->current()->exists())->toBeTrue()
            ->and(homeCard($this->member)['relation'])->toBe('Eigenaar');
    });

    it('declines an invitation: closed, audited, the link no longer works, the owner can invite again', function () {
        $invitee = User::factory()->create(['email' => 'nieuw@example.test']);
        $token = Str::random(64);
        $invitation = PropertyInvitation::factory()->for($this->property)->withToken($token)->create(['email' => 'nieuw@example.test']);

        $this->actingAs($invitee)->post("/my-invitations/{$invitation->id}/decline")
            ->assertRedirect('/dashboard');

        $invitation->refresh();
        expect($invitation->declined_at)->not->toBeNull()
            ->and($invitation->revoked_at)->not->toBeNull()
            ->and($invitation->accepted_at)->toBeNull()
            ->and(PropertyMembership::query()->where('user_id', $invitee->id)->exists())->toBeFalse();

        $audit = AuditLog::query()->where('event', AuditEvent::PROPERTY_INVITATION_DECLINED)->sole();
        expect($audit->actor_user_id)->toBe($invitee->id)
            ->and(json_encode($audit->metadata))->not->toContain('nieuw@example.test');

        $this->actingAs($invitee)->post("/property-invitations/{$token}/accept")->assertSessionHasErrors('invitation');
        $this->actingAs($invitee)->post("/my-invitations/{$invitation->id}/accept")->assertNotFound();
        $this->actingAs($invitee)->get($this->url)->assertNotFound();

        $this->actingAs($this->owner)->post("{$this->url}/invitations", ['email' => 'nieuw@example.test', 'role' => 'family'])
            ->assertSessionHasNoErrors();
    });

    it('refuses invitations of someone else, expired, revoked or for an unverified account', function () {
        $invitee = User::factory()->create(['email' => 'nieuw@example.test']);
        $stranger = User::factory()->create();
        $open = invitationFor('nieuw@example.test');
        $expired = invitationFor('nieuw@example.test', ['expires_at' => now()->subMinute(), 'property_id' => Property::factory()]);
        $revoked = invitationFor('nieuw@example.test', ['revoked_at' => now(), 'property_id' => Property::factory()]);

        foreach (['accept', 'decline'] as $action) {
            $this->actingAs($stranger)->post("/my-invitations/{$open->id}/{$action}")->assertNotFound();
            $this->actingAs($this->owner)->post("/my-invitations/{$open->id}/{$action}")->assertNotFound();
            $this->actingAs($invitee)->post("/my-invitations/{$expired->id}/{$action}")->assertNotFound();
            $this->actingAs($invitee)->post("/my-invitations/{$revoked->id}/{$action}")->assertNotFound();
        }

        $invitee->forceFill(['email_verified_at' => null])->save();
        $this->actingAs($invitee)->post("/my-invitations/{$open->id}/accept")->assertRedirect('/email/verify');

        expect($open->refresh()->isPending())->toBeTrue()
            ->and(PropertyMembership::query()->where('user_id', $invitee->id)->exists())->toBeFalse();
        $this->app['auth']->forgetGuards();
        $this->post("/my-invitations/{$open->id}/accept")->assertRedirect('/login');
    });

    it('rejects a declined state the database does not allow', function () {
        $invitation = invitationFor('nieuw@example.test');

        expect(fn () => $invitation->forceFill(['declined_at' => now()])->save())
            ->toThrow(QueryException::class);
    });
});

describe('tabbed property page', function () {
    it('gives the member the household tabs but no access management or owner-only data', function () {
        Document::factory()->for($this->property)->ownersOnly()->create();

        $this->actingAs($this->member)->get("{$this->url}?tab=documents")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Properties/Show')
                ->where('relation', 'member')
                ->has('documents', 0)
                ->where('can.manageAccess', false)
                ->where('can.update', false)
                ->missing('invitations')
                ->missing('grants'));
    });

    it('does not open the page for a company through a work order alone', function () {
        $company = Organization::factory()->create();
        $technician = memberOf($company, OrganizationRole::Technician);
        WorkOrder::factory()->for($this->property)->for($company)->create(['assigned_to_user_id' => $technician->id]);

        $this->actingAs($technician)->get("{$this->url}?tab=overview")->assertNotFound();
        $this->actingAs($technician)->get('/dashboard')
            ->assertInertia(fn (Assert $page) => $page->has('homes', 0));
    });
});
