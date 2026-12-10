<?php

use App\Domain\Access\Enums\AccessPermission;
use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Properties\Enums\MembershipStatus;
use App\Domain\Properties\Enums\PropertyRole;
use App\Domain\Properties\Notifications\PropertyInvitationNotification;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\PropertyInvitation;
use App\Models\PropertyMembership;
use App\Models\PropertyOwnership;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
    [$this->property, $this->owner] = propertyWithOwner();
    $this->url = "/properties/{$this->property->id}";
});

function invitePerson(object $test, User $actor, string $email, PropertyRole $role = PropertyRole::Family)
{
    return $test->actingAs($actor)->post("{$test->url}/invitations", ['email' => $email, 'role' => $role->value]);
}

it('lets an owner invite a family member who can then read the property', function () {
    invitePerson($this, $this->owner, 'Fien@Example.test')->assertSessionHasNoErrors();

    $invitation = PropertyInvitation::query()->sole();
    $token = sentToken(PropertyInvitationNotification::class, 'fien@example.test');
    expect($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->expires_at->equalTo(now()->addHours(72)))->toBeTrue();

    $fien = User::factory()->create(['email' => 'fien@example.test']);
    $this->actingAs($fien)->get("/property-invitations/{$token}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'ready')->where('invitation.roleLabel', 'Gezinslid'));
    $this->actingAs($fien)->post("/property-invitations/{$token}/accept")->assertRedirect($this->url);

    $this->actingAs($fien)->get($this->url)->assertOk();
    expect(AuditLog::query()->where('event', AuditEvent::PROPERTY_INVITATION_ACCEPTED)->count())->toBe(1);
});

it('lets an owner add a co-owner with equal rights', function () {
    invitePerson($this, $this->owner, 'mede@example.test', PropertyRole::Owner);
    $token = sentToken(PropertyInvitationNotification::class, 'mede@example.test');
    $coOwner = User::factory()->create(['email' => 'mede@example.test']);

    $this->actingAs($coOwner)->post("/property-invitations/{$token}/accept");

    expect($this->property->currentOwnerships()->count())->toBe(2);
    $this->actingAs($coOwner)->get($this->url)->assertInertia(fn (Assert $page) => $page->where('can.manageAccess', true));
    invitePerson($this, $coOwner, 'nog@example.test')->assertSessionHasNoErrors();
});

it('turns a member invited as owner into an owner', function () {
    $member = User::factory()->create(['email' => 'lid@example.test']);
    PropertyMembership::factory()->for($this->property)->for($member)->create();

    invitePerson($this, $this->owner, 'lid@example.test', PropertyRole::Owner)->assertSessionHasNoErrors();
    $token = sentToken(PropertyInvitationNotification::class, 'lid@example.test');
    $this->actingAs($member)->post("/property-invitations/{$token}/accept");

    expect($this->property->currentOwnerships()->where('user_id', $member->id)->exists())->toBeTrue()
        ->and($this->property->memberships()->active()->count())->toBe(0);
});

it('does not let members, organizations or strangers invite people', function () {
    $member = User::factory()->create();
    PropertyMembership::factory()->for($this->property)->for($member)->create();
    $organization = Organization::factory()->create();
    $manager = memberOf($organization, OrganizationRole::Owner);
    shareWith($this->property, $organization, AccessPermission::Edit);

    invitePerson($this, $member, 'x@example.test')->assertForbidden();
    invitePerson($this, $manager, 'x@example.test')->assertForbidden();
    invitePerson($this, User::factory()->create(), 'x@example.test')->assertNotFound();

    expect(PropertyInvitation::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('rejects expired, revoked, reused and wrong-account invitation links', function () {
    invitePerson($this, $this->owner, 'a@example.test');
    $expired = sentToken(PropertyInvitationNotification::class, 'a@example.test');
    invitePerson($this, $this->owner, 'b@example.test');
    $revoked = sentToken(PropertyInvitationNotification::class, 'b@example.test');
    invitePerson($this, $this->owner, 'c@example.test');
    $used = sentToken(PropertyInvitationNotification::class, 'c@example.test');

    $b = PropertyInvitation::query()->where('email', 'b@example.test')->sole();
    $this->actingAs($this->owner)->delete("{$this->url}/invitations/{$b->id}")->assertRedirect();

    $c = User::factory()->create(['email' => 'c@example.test']);
    $this->actingAs($c)->post("/property-invitations/{$used}/accept");
    $this->actingAs($c)->post("/property-invitations/{$used}/accept")->assertSessionHasErrors('invitation');

    $other = User::factory()->create(['email' => 'b@example.test']);
    $this->actingAs($other)->post("/property-invitations/{$revoked}/accept")->assertSessionHasErrors('invitation');

    $this->travel(73)->hours();
    $a = User::factory()->create(['email' => 'a@example.test']);
    $this->actingAs($a)->post("/property-invitations/{$expired}/accept")->assertSessionHasErrors('invitation');

    $this->actingAs($a)->get($this->url)->assertNotFound();
    $this->actingAs($other)->get($this->url)->assertNotFound();
});

it('cannot be accepted by another account or an unverified one', function () {
    invitePerson($this, $this->owner, 'fien@example.test');
    $token = sentToken(PropertyInvitationNotification::class, 'fien@example.test');

    $this->actingAs(User::factory()->create())->post("/property-invitations/{$token}/accept")->assertSessionHasErrors('invitation');
    $this->actingAs(User::factory()->unverified()->create(['email' => 'fien@example.test']))
        ->post("/property-invitations/{$token}/accept")
        ->assertRedirect('/email/verify');
});

it('removes a member, who loses access on the next request', function () {
    $member = User::factory()->create();
    $membership = PropertyMembership::factory()->for($this->property)->for($member)->create();
    $this->actingAs($member)->get($this->url)->assertOk();

    $this->actingAs($this->owner)->delete("{$this->url}/members/{$membership->id}")->assertRedirect();

    expect($membership->fresh()?->status)->toBe(MembershipStatus::Removed);
    $this->actingAs($member)->get($this->url)->assertNotFound();
    expect(AuditLog::query()->where('event', AuditEvent::PROPERTY_MEMBER_REMOVED)->count())->toBe(1);
});

it('always keeps at least one owner', function () {
    $this->actingAs($this->owner)->post("{$this->url}/leave")->assertSessionHasErrors('owner');

    $ownership = PropertyOwnership::query()->where('user_id', $this->owner->id)->sole();
    $this->actingAs($this->owner)->delete("{$this->url}/owners/{$ownership->id}")->assertSessionHasErrors('owner');

    expect($ownership->fresh()?->isCurrent())->toBeTrue();
});

it('lets an owner step down when another owner remains, keeping the history', function () {
    $coOwner = User::factory()->create();
    PropertyOwnership::factory()->for($this->property)->for($coOwner)->create();

    $this->actingAs($this->owner)->post("{$this->url}/leave")->assertRedirect('/properties');

    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
    expect(PropertyOwnership::query()->where('user_id', $this->owner->id)->sole()->valid_until)->not->toBeNull()
        ->and(AuditLog::query()->where('event', AuditEvent::PROPERTY_OWNERSHIP_ENDED)->count())->toBe(1);
});

it('lets a member leave', function () {
    $member = User::factory()->create();
    PropertyMembership::factory()->for($this->property)->for($member)->create();

    $this->actingAs($member)->post("{$this->url}/leave")->assertRedirect('/properties');

    $this->actingAs($member)->get($this->url)->assertNotFound();
});

it('returns 404 for people of another property (scoped bindings)', function () {
    [$otherProperty, $otherOwner] = propertyWithOwner();
    $otherMember = PropertyMembership::factory()->for($otherProperty)->create();
    $otherOwnership = PropertyOwnership::query()->where('user_id', $otherOwner->id)->sole();
    $otherInvitation = PropertyInvitation::factory()->for($otherProperty)->create();

    $this->actingAs($this->owner)->delete("{$this->url}/members/{$otherMember->id}")->assertNotFound();
    $this->actingAs($this->owner)->delete("{$this->url}/owners/{$otherOwnership->id}")->assertNotFound();
    $this->actingAs($this->owner)->delete("{$this->url}/invitations/{$otherInvitation->id}")->assertNotFound();

    expect($otherMember->fresh()?->isActive())->toBeTrue()
        ->and($otherOwnership->fresh()?->isCurrent())->toBeTrue()
        ->and($otherInvitation->fresh()?->revoked_at)->toBeNull();
});
