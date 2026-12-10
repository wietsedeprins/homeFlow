<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Access\Notifications\AccessGrantInvitationNotification;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\OrganizationContext;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PropertyAccessGrant;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
    [$this->property, $this->owner] = propertyWithOwner();
    $this->url = "/properties/{$this->property->id}";
    $this->company = Organization::factory()->create(['name' => 'Installateur']);
    $this->companyOwner = memberOf($this->company, OrganizationRole::Owner, User::factory()->create(['email' => 'baas@installateur.test']));
});

function share(object $test, User $actor, string $email = 'baas@installateur.test', string $permission = 'view', ?string $expiresOn = null)
{
    return $test->actingAs($actor)->post("{$test->url}/access-grants", [
        'email' => $email,
        'permission' => $permission,
        'expires_on' => $expiresOn,
    ]);
}

it('keeps ownership and access apart: being an organization member gives no access', function () {
    $this->actingAs($this->companyOwner)->get($this->url)->assertNotFound();
});

it('shares a property with a company once its owner or admin accepts', function () {
    share($this, $this->owner, permission: 'edit')->assertSessionHasNoErrors();
    $token = sentToken(AccessGrantInvitationNotification::class, 'baas@installateur.test');

    // Pending: no access yet.
    $this->actingAs($this->companyOwner)->get($this->url)->assertNotFound();

    $this->actingAs($this->companyOwner)->get("/access-invitations/{$token}")
        ->assertInertia(fn (Assert $page) => $page
            ->component('Properties/AccessInvitation')
            ->where('state', 'ready')
            ->where('invitation.permission', 'Bewerken')
            ->where('organizations.0.id', $this->company->id)
            ->missing('invitation.address')
        );
    $this->actingAs($this->companyOwner)
        ->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id])
        ->assertRedirect($this->url);

    $grant = PropertyAccessGrant::query()->sole();
    expect($grant->grantee_organization_id)->toBe($this->company->id)
        ->and($grant->isActive())->toBeTrue()
        ->and(AuditLog::query()->where('event', AuditEvent::ACCESS_GRANT_CREATED)->count())->toBe(1)
        ->and(AuditLog::query()->where('event', AuditEvent::ACCESS_GRANT_ACCEPTED)->count())->toBe(1);
    $this->actingAs($this->companyOwner)->get($this->url)->assertOk();
});

it('applies the organization role on top of the grant', function (OrganizationRole $role, AccessPermission $permission, int $view, int $edit) {
    $member = memberOf($this->company, $role);
    shareWith($this->property, $this->company, $permission);

    $this->actingAs($member)->get($this->url)->assertStatus($view);
    $this->actingAs($member)->put($this->url, [
        'name' => 'Gewijzigd', 'street' => 'Teststraat', 'house_number' => '1', 'postal_code' => '9000', 'city' => 'Testgem',
    ])->assertStatus($edit);
})->with([
    'manager, edit grant' => [OrganizationRole::Manager, AccessPermission::Edit, 200, 302],
    'manager, view grant' => [OrganizationRole::Manager, AccessPermission::View, 200, 403],
    'admin, edit grant' => [OrganizationRole::Admin, AccessPermission::Edit, 200, 302],
    'viewer, edit grant' => [OrganizationRole::Viewer, AccessPermission::Edit, 200, 403],
    'technician, edit grant' => [OrganizationRole::Technician, AccessPermission::Edit, 404, 404],
]);

it('stops access on the very next request after the owner revokes it', function () {
    $manager = memberOf($this->company, OrganizationRole::Manager);
    $grant = shareWith($this->property, $this->company);
    $this->actingAs($manager)->get($this->url)->assertOk();

    $this->actingAs($this->owner)->delete("{$this->url}/access-grants/{$grant->id}")->assertRedirect();

    $this->actingAs($manager)->get($this->url)->assertNotFound();
    $this->actingAs($manager)->get('/properties')->assertInertia(fn (Assert $page) => $page->where('shared.data', []));
    expect(AuditLog::query()->where('event', AuditEvent::ACCESS_GRANT_REVOKED)->count())->toBe(1);
});

it('stops access when the end date has passed', function () {
    share($this, $this->owner, expiresOn: now()->addDays(2)->format('Y-m-d'));
    $token = sentToken(AccessGrantInvitationNotification::class, 'baas@installateur.test');
    $this->actingAs($this->companyOwner)->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id]);
    $this->actingAs($this->companyOwner)->get($this->url)->assertOk();

    $this->travel(4)->days();

    $this->actingAs($this->companyOwner)->get($this->url)->assertNotFound();
});

it('rejects an end date in the past', function () {
    share($this, $this->owner, expiresOn: now()->subDay()->format('Y-m-d'))->assertSessionHasErrors('expires_on');

    expect(PropertyAccessGrant::query()->count())->toBe(0);
});

it('only lets the invited contact accept, as owner or admin of the organization', function () {
    share($this, $this->owner);
    $token = sentToken(AccessGrantInvitationNotification::class, 'baas@installateur.test');

    $colleague = memberOf($this->company, OrganizationRole::Owner);
    $this->actingAs($colleague)->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id])
        ->assertSessionHasErrors('invitation');

    $managerContact = User::factory()->create(['email' => 'manager@installateur.test']);
    memberOf($this->company, OrganizationRole::Manager, $managerContact);
    share($this, $this->owner, 'manager@installateur.test');
    $managerToken = sentToken(AccessGrantInvitationNotification::class, 'manager@installateur.test');
    $this->actingAs($managerContact)->get("/access-invitations/{$managerToken}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'no_organization'));
    $this->actingAs($managerContact)->post("/access-invitations/{$managerToken}/accept", ['organization_id' => $this->company->id])
        ->assertSessionHasErrors('organization_id');

    $foreign = Organization::factory()->create();
    $this->actingAs($this->companyOwner)->post("/access-invitations/{$token}/accept", ['organization_id' => $foreign->id])
        ->assertSessionHasErrors('organization_id');

    expect(PropertyAccessGrant::query()->whereNotNull('accepted_at')->count())->toBe(0);
});

it('cannot be accepted twice or after it was revoked or expired', function () {
    share($this, $this->owner);
    $token = sentToken(AccessGrantInvitationNotification::class, 'baas@installateur.test');
    $this->actingAs($this->companyOwner)->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id]);
    $this->actingAs($this->companyOwner)->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id])
        ->assertSessionHasErrors('invitation');

    $other = Organization::factory()->create();
    $otherAdmin = memberOf($other, OrganizationRole::Admin, User::factory()->create(['email' => 'admin@ander.test']));

    share($this, $this->owner, 'admin@ander.test');
    $revokedToken = sentToken(AccessGrantInvitationNotification::class, 'admin@ander.test');
    $pending = PropertyAccessGrant::query()->whereNull('accepted_at')->sole();
    $this->actingAs($this->owner)->delete("{$this->url}/access-grants/{$pending->id}");
    $this->actingAs($otherAdmin)->post("/access-invitations/{$revokedToken}/accept", ['organization_id' => $other->id])
        ->assertSessionHasErrors('invitation');

    $this->actingAs($otherAdmin)->get("/access-invitations/{$revokedToken}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid')->missing('invitation'));
    $this->actingAs($otherAdmin)->get($this->url)->assertNotFound();
});

it('does not grant a second access to the same organization', function () {
    shareWith($this->property, $this->company);
    share($this, $this->owner);
    $token = sentToken(AccessGrantInvitationNotification::class, 'baas@installateur.test');

    $this->actingAs($this->companyOwner)->post("/access-invitations/{$token}/accept", ['organization_id' => $this->company->id])
        ->assertSessionHasErrors('organization_id');
});

it('only lets owners share or revoke', function () {
    $grant = shareWith($this->property, $this->company, AccessPermission::Edit);

    share($this, $this->companyOwner)->assertForbidden();
    $this->actingAs($this->companyOwner)->delete("{$this->url}/access-grants/{$grant->id}")->assertForbidden();
    share($this, User::factory()->create())->assertNotFound();

    expect($grant->fresh()?->revoked_at)->toBeNull();
});

it('returns 404 when revoking a grant through another property', function () {
    [$otherProperty] = propertyWithOwner();
    $foreignGrant = shareWith($otherProperty, $this->company);

    $this->actingAs($this->owner)->delete("{$this->url}/access-grants/{$foreignGrant->id}")->assertNotFound();

    expect($foreignGrant->fresh()?->revoked_at)->toBeNull();
});

it('only gives access in the context of the organization that received the grant', function () {
    $user = memberOf($this->company, OrganizationRole::Manager);
    $otherCompany = Organization::factory()->create(['name' => 'AAA eerst']);
    memberOf($otherCompany, OrganizationRole::Owner, $user);
    shareWith($this->property, $this->company);

    $this->actingAs($user)->withSession([OrganizationContext::SESSION_KEY => $otherCompany->id])
        ->get($this->url)->assertNotFound();
    $this->actingAs($user)->withSession([OrganizationContext::SESSION_KEY => $this->company->id])
        ->get($this->url)->assertOk();
});

it('shows the owner the grants and their status', function () {
    shareWith($this->property, $this->company, AccessPermission::Edit);
    share($this, $this->owner, 'nieuw@bedrijf.test');

    $this->actingAs($this->owner)->get($this->url)
        ->assertInertia(fn (Assert $page) => $page
            ->has('grants', 2)
            ->where('grants', fn ($grants) => collect($grants)->pluck('status')->sort()->values()->all() === ['active', 'pending'])
        );
});
