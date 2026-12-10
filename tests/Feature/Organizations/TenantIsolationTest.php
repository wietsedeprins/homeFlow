<?php

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\OrganizationMember;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->orgA = Organization::factory()->create(['name' => 'Bedrijf A']);
    $this->orgB = Organization::factory()->create(['name' => 'Bedrijf B']);
    $this->ownerA = memberOf($this->orgA, OrganizationRole::Owner);
    $this->ownerB = memberOf($this->orgB, OrganizationRole::Owner);
    $this->techB = memberOf($this->orgB, OrganizationRole::Technician);
    $this->techBMembership = OrganizationMember::query()->where('user_id', $this->techB->id)->sole();
});

it('lists only members of the own organization', function () {
    $this->actingAs($this->ownerA)->get('/organization/members')
        ->assertInertia(fn (Assert $page) => $page
            ->has('members', 1)
            ->where('members.0.name', $this->ownerA->name)
        );
});

it('returns 404 when changing the role of another organization\'s member', function () {
    $this->actingAs($this->ownerA)
        ->patch("/organization/members/{$this->techBMembership->id}", ['role' => 'viewer'])
        ->assertNotFound();

    expect($this->techBMembership->fresh()?->role)->toBe(OrganizationRole::Technician);
});

it('returns 404 when removing another organization\'s member', function () {
    $this->actingAs($this->ownerA)
        ->delete("/organization/members/{$this->techBMembership->id}")
        ->assertNotFound();

    expect($this->techBMembership->fresh()?->isActive())->toBeTrue();
});

it('returns 404 when revoking another organization\'s invitation', function () {
    $invitation = OrganizationInvitation::factory()->for($this->orgB)->create();

    $this->actingAs($this->ownerA)
        ->delete("/organization/invitations/{$invitation->id}")
        ->assertNotFound();

    expect($invitation->fresh()?->revoked_at)->toBeNull();
});

it('never shows another organization\'s invitations', function () {
    OrganizationInvitation::factory()->for($this->orgB)->create(['email' => 'geheim@example.test']);

    $this->actingAs($this->ownerA)->get('/organization/members')
        ->assertInertia(fn (Assert $page) => $page->where('invitations', []));
});

it('does not list foreign organizations in the switcher', function () {
    $this->actingAs($this->ownerA)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('organizations', 1)
            ->where('organizations.0.name', 'Bedrijf A')
        );
});

it('does not leak organization data to guests', function () {
    $this->get('/organization/members')->assertRedirect('/login');
    $this->get('/organization/settings')->assertRedirect('/login');
    $this->put("/organizations/{$this->orgA->id}/switch")->assertRedirect('/login');
});
