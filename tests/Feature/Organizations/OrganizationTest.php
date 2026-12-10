<?php

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\OrganizationContext;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Inertia\Testing\AssertableInertia as Assert;

it('lets a verified user create an organization and become its owner', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/organizations', [
        'name' => 'Testbedrijf',
        'legal_name' => 'Testbedrijf BV',
        'vat_number' => 'be 0123.456.789',
    ])->assertRedirect('/dashboard');

    $organization = Organization::query()->where('name', 'Testbedrijf')->sole();
    expect($organization->vat_number)->toBe('BE0123456789')
        ->and($user->activeMembershipIn($organization)?->role)->toBe(OrganizationRole::Owner)
        ->and(session(OrganizationContext::SESSION_KEY))->toBe($organization->id)
        ->and(AuditLog::query()->where('event', AuditEvent::ORGANIZATION_CREATED)->count())->toBe(1);
});

it('validates the organization details', function () {
    $this->actingAs(User::factory()->create())
        ->post('/organizations', ['name' => '', 'vat_number' => '1234'])
        ->assertSessionHasErrors(['name', 'vat_number']);

    expect(Organization::query()->count())->toBe(0);
});

it('does not let an unverified user create an organization', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->post('/organizations', ['name' => 'Testbedrijf'])
        ->assertRedirect('/email/verify');

    expect(Organization::query()->count())->toBe(0);
});

it('sends users without a membership to the create page instead of organization data', function () {
    $this->actingAs(User::factory()->create())
        ->get('/organization/members')
        ->assertRedirect('/organizations/create');
});

it('shares the current organization and role with the frontend', function () {
    $organization = Organization::factory()->create(['name' => 'Mijn Bedrijf']);
    $user = memberOf($organization, OrganizationRole::Technician);

    $this->actingAs($user)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('currentOrganization.name', 'Mijn Bedrijf')
            ->where('currentOrganization.role', 'technician')
            ->where('currentOrganization.can.manageMembers', false)
            ->has('organizations', 1)
        );
});

it('switches between own organizations only', function () {
    $first = Organization::factory()->create();
    $second = Organization::factory()->create();
    $foreign = Organization::factory()->create();
    $user = memberOf($first);
    memberOf($second, OrganizationRole::Viewer, $user);
    memberOf($foreign);

    $this->actingAs($user)->put("/organizations/{$second->id}/switch")->assertRedirect();
    expect(session(OrganizationContext::SESSION_KEY))->toBe($second->id);

    $this->actingAs($user)->put("/organizations/{$foreign->id}/switch")->assertNotFound();
    expect(session(OrganizationContext::SESSION_KEY))->toBe($second->id);
});

it('ignores a forged organization id in the session', function () {
    $own = Organization::factory()->create(['name' => 'Eigen']);
    $foreign = Organization::factory()->create(['name' => 'Vreemd']);
    $user = memberOf($own);
    memberOf($foreign);

    $this->actingAs($user)
        ->withSession([OrganizationContext::SESSION_KEY => $foreign->id])
        ->get('/organization/settings')
        ->assertInertia(fn (Assert $page) => $page->where('organization.name', 'Eigen'));
});

it('lets only owners and admins update the organization', function (OrganizationRole $role, bool $allowed) {
    $organization = Organization::factory()->create(['name' => 'Oud']);
    $user = memberOf($organization, $role);

    $response = $this->actingAs($user)->put('/organization/settings', ['name' => 'Nieuw']);

    if ($allowed) {
        $response->assertRedirect();
        expect($organization->fresh()?->name)->toBe('Nieuw');
    } else {
        $response->assertForbidden();
        expect($organization->fresh()?->name)->toBe('Oud');
    }
})->with([
    'owner' => [OrganizationRole::Owner, true],
    'admin' => [OrganizationRole::Admin, true],
    'manager' => [OrganizationRole::Manager, false],
    'technician' => [OrganizationRole::Technician, false],
    'viewer' => [OrganizationRole::Viewer, false],
]);
