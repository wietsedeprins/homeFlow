<?php

use App\Domain\Organizations\Enums\MembershipStatus;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->organization = Organization::factory()->create();
    $this->owner = memberOf($this->organization, OrganizationRole::Owner);
});

function membership(User $user, Organization $organization): OrganizationMember
{
    return OrganizationMember::query()
        ->where('user_id', $user->id)
        ->where('organization_id', $organization->id)
        ->sole();
}

it('lets an owner change a role and logs it', function () {
    $tech = memberOf($this->organization, OrganizationRole::Technician);

    $this->actingAs($this->owner)
        ->patch('/organization/members/'.membership($tech, $this->organization)->id, ['role' => 'manager'])
        ->assertRedirect();

    expect(membership($tech, $this->organization)->role)->toBe(OrganizationRole::Manager);
    $log = AuditLog::query()->where('event', AuditEvent::MEMBER_ROLE_CHANGED)->sole();
    expect($log->metadata)->toMatchArray(['from' => 'technician', 'to' => 'manager']);
});

it('does not let an admin promote to owner or touch an owner', function () {
    $admin = memberOf($this->organization, OrganizationRole::Admin);
    $tech = memberOf($this->organization, OrganizationRole::Technician);

    $this->actingAs($admin)
        ->patch('/organization/members/'.membership($tech, $this->organization)->id, ['role' => 'owner'])
        ->assertForbidden();
    $this->actingAs($admin)
        ->patch('/organization/members/'.membership($this->owner, $this->organization)->id, ['role' => 'viewer'])
        ->assertForbidden();
    $this->actingAs($admin)
        ->delete('/organization/members/'.membership($this->owner, $this->organization)->id)
        ->assertForbidden();

    expect(membership($tech, $this->organization)->role)->toBe(OrganizationRole::Technician)
        ->and(membership($this->owner, $this->organization)->role)->toBe(OrganizationRole::Owner);
});

it('does not let managers, technicians or viewers manage members', function (OrganizationRole $role) {
    $actor = memberOf($this->organization, $role);
    $target = memberOf($this->organization, OrganizationRole::Viewer);
    $targetMembership = membership($target, $this->organization);

    $this->actingAs($actor)->patch("/organization/members/{$targetMembership->id}", ['role' => 'admin'])->assertForbidden();
    $this->actingAs($actor)->delete("/organization/members/{$targetMembership->id}")->assertForbidden();

    expect($targetMembership->fresh()?->role)->toBe(OrganizationRole::Viewer)
        ->and($targetMembership->fresh()?->isActive())->toBeTrue();
})->with([OrganizationRole::Manager, OrganizationRole::Technician, OrganizationRole::Viewer]);

it('hides colleagues e-mail addresses and invitations from non-managers', function () {
    $viewer = memberOf($this->organization, OrganizationRole::Viewer);

    $this->actingAs($viewer)->get('/organization/members')
        ->assertInertia(fn (Assert $page) => $page
            ->component('Organizations/Members')
            ->where('canManage', false)
            ->where('invitations', [])
            ->where('members', fn ($members) => collect($members)
                ->every(fn ($member) => $member['isYou'] ? $member['email'] === $viewer->email : $member['email'] === null))
        );
});

it('always keeps at least one owner', function () {
    $ownerMembership = membership($this->owner, $this->organization);

    $this->actingAs($this->owner)->post('/organization/leave')->assertSessionHasErrors('member');
    expect($ownerMembership->fresh()?->isActive())->toBeTrue();

    $secondOwner = memberOf($this->organization, OrganizationRole::Owner);
    $this->actingAs($secondOwner)
        ->patch("/organization/members/{$ownerMembership->id}", ['role' => 'admin'])
        ->assertRedirect();
    $this->actingAs($secondOwner)->post('/organization/leave')->assertSessionHasErrors('member');

    expect(membership($secondOwner, $this->organization)->isActive())->toBeTrue();
});

it('does not let an owner remove themselves through member management', function () {
    $this->actingAs($this->owner)
        ->delete('/organization/members/'.membership($this->owner, $this->organization)->id)
        ->assertForbidden();
});

it('removes a member, who loses access on the very next request', function () {
    $tech = memberOf($this->organization, OrganizationRole::Technician);
    $techMembership = membership($tech, $this->organization);

    $this->actingAs($tech)->get('/organization/members')->assertOk();

    $this->actingAs($this->owner)->delete("/organization/members/{$techMembership->id}")->assertRedirect();

    expect($techMembership->fresh()?->status)->toBe(MembershipStatus::Removed)
        ->and(AuditLog::query()->where('event', AuditEvent::MEMBER_REMOVED)->count())->toBe(1);

    $this->actingAs($tech)->get('/organization/members')->assertRedirect('/organizations/create');
    $this->actingAs($tech)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('currentOrganization', null)->where('organizations', []));
});

it('lets a non-owner leave the organization', function () {
    $tech = memberOf($this->organization, OrganizationRole::Technician);

    $this->actingAs($tech)->post('/organization/leave')->assertRedirect();

    expect(membership($tech, $this->organization)->isActive())->toBeFalse()
        ->and(AuditLog::query()->where('event', AuditEvent::MEMBER_LEFT)->count())->toBe(1);
});
