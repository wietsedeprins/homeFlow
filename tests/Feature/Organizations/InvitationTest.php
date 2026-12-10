<?php

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Domain\Organizations\Notifications\OrganizationInvitationNotification;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationInvitation;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->freezeSecond();
    Notification::fake();
    $this->organization = Organization::factory()->create(['name' => 'Demo Installaties']);
    $this->owner = memberOf($this->organization, OrganizationRole::Owner);
});

function invite(object $test, User $actor, string $email, OrganizationRole $role = OrganizationRole::Technician)
{
    return $test->actingAs($actor)->post('/organization/invitations', ['email' => $email, 'role' => $role->value]);
}

it('lets an owner invite an employee by e-mail with a hashed, expiring token', function () {
    invite($this, $this->owner, 'Collega@Example.test')->assertRedirect()->assertSessionHasNoErrors();

    $invitation = OrganizationInvitation::query()->sole();
    $token = sentInvitationToken('collega@example.test');

    expect($invitation->email)->toBe('collega@example.test')
        ->and($token)->toMatch('/^[A-Za-z0-9]{64}$/')
        ->and($invitation->token_hash)->toBe(hash('sha256', $token))
        ->and($invitation->token_hash)->not->toBe($token)
        ->and($invitation->expires_at->equalTo(now()->addHours(72)))->toBeTrue()
        ->and(AuditLog::query()->where('event', AuditEvent::INVITATION_CREATED)->count())->toBe(1);
});

it('queues the invitation mail encrypted, because it carries the plain token', function () {
    $notification = new OrganizationInvitationNotification(OrganizationInvitation::factory()->create(), 'x');

    expect($notification)->toBeInstanceOf(ShouldQueue::class)->toBeInstanceOf(ShouldBeEncrypted::class);
});

it('takes the invitation lifetime from configuration', function () {
    config(['homeflow.invitations.expire_hours' => 24]);

    invite($this, $this->owner, 'collega@example.test');

    expect(OrganizationInvitation::query()->sole()->expires_at->equalTo(now()->addHours(24)))->toBeTrue();
});

it('lets an admin invite, but not as owner', function () {
    $admin = memberOf($this->organization, OrganizationRole::Admin);

    invite($this, $admin, 'tech@example.test')->assertSessionHasNoErrors();
    invite($this, $admin, 'baas@example.test', OrganizationRole::Owner)->assertForbidden();

    expect(OrganizationInvitation::query()->pluck('email')->all())->toBe(['tech@example.test']);
});

it('does not let other roles invite', function (OrganizationRole $role) {
    $member = memberOf($this->organization, $role);

    invite($this, $member, 'iemand@example.test')->assertForbidden();

    expect(OrganizationInvitation::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([OrganizationRole::Manager, OrganizationRole::Technician, OrganizationRole::Viewer]);

it('does not invite someone who is already a member', function () {
    $existing = memberOf($this->organization, OrganizationRole::Viewer);

    invite($this, $this->owner, strtoupper($existing->email))->assertSessionHasErrors('email');

    expect(OrganizationInvitation::query()->count())->toBe(0);
});

it('revokes the previous open invitation when re-inviting the same address', function () {
    invite($this, $this->owner, 'collega@example.test');
    $firstToken = sentInvitationToken('collega@example.test');
    invite($this, $this->owner, 'collega@example.test');

    expect(OrganizationInvitation::query()->open()->count())->toBe(1)
        ->and(OrganizationInvitation::query()->whereNotNull('revoked_at')->count())->toBe(1);

    $invitee = User::factory()->create(['email' => 'collega@example.test']);
    $this->actingAs($invitee)->post("/invitations/{$firstToken}/accept")->assertSessionHasErrors('invitation');
});

it('lets the invited user accept and join the organization', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $invitee = User::factory()->create(['email' => 'collega@example.test']);

    $this->actingAs($invitee)->get("/invitations/{$token}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Invitations/Show')
            ->where('state', 'ready')
            ->where('invitation.organizationName', 'Demo Installaties')
            ->where('invitation.email', 'c******@example.test')
        );

    $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertRedirect('/dashboard');

    expect($invitee->activeMembershipIn($this->organization)?->role)->toBe(OrganizationRole::Technician)
        ->and(OrganizationInvitation::query()->sole()->accepted_by_user_id)->toBe($invitee->id)
        ->and(AuditLog::query()->where('event', AuditEvent::INVITATION_ACCEPTED)->count())->toBe(1);
});

it('cannot be used twice', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $invitee = User::factory()->create(['email' => 'collega@example.test']);
    $this->actingAs($invitee)->post("/invitations/{$token}/accept");

    $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertSessionHasErrors('invitation');
    $this->get("/invitations/{$token}")->assertInertia(fn (Assert $page) => $page->where('state', 'invalid'));
});

it('expires after the configured time', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $invitee = User::factory()->create(['email' => 'collega@example.test']);

    $this->travel(72)->hours();
    $this->travel(1)->minutes();

    $this->actingAs($invitee)->get("/invitations/{$token}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid')->missing('invitation'));
    $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertSessionHasErrors('invitation');

    expect($invitee->activeMembershipIn($this->organization))->toBeNull();
});

it('cannot be accepted after it was revoked', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $invitation = OrganizationInvitation::query()->sole();

    $this->actingAs($this->owner)->delete("/organization/invitations/{$invitation->id}")->assertRedirect();

    $invitee = User::factory()->create(['email' => 'collega@example.test']);
    $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertSessionHasErrors('invitation');
    expect($invitee->activeMembershipIn($this->organization))->toBeNull();
});

it('cannot be accepted by another account', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $other = User::factory()->create(['email' => 'iemand-anders@example.test']);

    $this->actingAs($other)->get("/invitations/{$token}")
        ->assertInertia(fn (Assert $page) => $page->where('state', 'wrong_account'));
    $this->actingAs($other)->post("/invitations/{$token}/accept")->assertSessionHasErrors('invitation');

    expect($other->activeMembershipIn($this->organization))->toBeNull();
});

it('requires a verified e-mail address to accept', function () {
    invite($this, $this->owner, 'collega@example.test');
    $token = sentInvitationToken('collega@example.test');
    $invitee = User::factory()->unverified()->create(['email' => 'collega@example.test']);

    $this->actingAs($invitee)->post("/invitations/{$token}/accept")->assertRedirect('/email/verify');

    expect($invitee->activeMembershipIn($this->organization))->toBeNull();
});

it('reveals nothing for an unknown token', function () {
    $this->get('/invitations/'.str_repeat('a', 64))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('state', 'invalid')->missing('invitation'));
});

it('rate limits token guessing', function () {
    foreach (range(1, 20) as $attempt) {
        $this->get('/invitations/'.str_repeat('b', 64))->assertOk();
    }

    $this->get('/invitations/'.str_repeat('b', 64))->assertTooManyRequests();
});
