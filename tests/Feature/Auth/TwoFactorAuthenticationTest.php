<?php

use App\Domain\Organizations\Enums\OrganizationRole;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Database\Factories\UserFactory;
use PragmaRX\Google2FA\Google2FA;

/*
 * Two-factor authentication (ADR 0016): TOTP with recovery codes, mandatory for owners and
 * admins of an organization, optional for everyone else.
 */

function totpFor(string $secret): string
{
    return app(Google2FA::class)->getCurrentOtp($secret);
}

/** An owner of an active organization who has not set up two-factor authentication yet. */
function ownerWithoutTwoFactor(OrganizationRole $role = OrganizationRole::Owner): User
{
    $user = User::factory()->create();
    OrganizationMember::factory()->for(Organization::factory())->for($user)->role($role)->create();

    return $user;
}

function confirmedPassword(): array
{
    return ['auth.password_confirmed_at' => time()];
}

it('sends owners and admins without two-factor authentication to the security page first', function (OrganizationRole $role) {
    $user = ownerWithoutTwoFactor($role);

    foreach (['/dashboard', '/properties', '/organization/members', '/organization/billing', '/customers'] as $url) {
        $this->actingAs($user)->get($url)->assertRedirect('/settings/security');
    }

    // Writes are refused too, not only pages.
    $this->actingAs($user)->post('/properties', [])->assertRedirect('/settings/security');
    $this->actingAs($user)->postJson('/organization/invitations', [])->assertForbidden();
})->with([
    'owner' => [OrganizationRole::Owner],
    'admin' => [OrganizationRole::Admin],
]);

it('does not require two-factor authentication from other roles or homeowners', function (OrganizationRole $role) {
    $user = ownerWithoutTwoFactor($role);

    $this->actingAs($user)->get('/dashboard')->assertOk();
})->with([
    'manager' => [OrganizationRole::Manager],
    'technician' => [OrganizationRole::Technician],
    'viewer' => [OrganizationRole::Viewer],
]);

it('lets a homeowner without an organization work without two-factor authentication', function () {
    $this->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
});

it('asks for the password before showing the security page', function () {
    $user = ownerWithoutTwoFactor();

    $this->actingAs($user)->get('/settings/security')->assertRedirect('/user/confirm-password');
    $this->actingAs($user)->get('/user/confirm-password')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/ConfirmPassword'));
});

it('sets up two-factor authentication only after a valid code', function () {
    $user = ownerWithoutTwoFactor();
    $session = confirmedPassword();

    $this->actingAs($user)->withSession($session)->post('/user/two-factor-authentication')->assertRedirect();
    $user->refresh();
    expect($user->two_factor_secret)->not->toBeNull()
        ->and($user->hasConfirmedTwoFactor())->toBeFalse();

    // Still pending: the owner is still held on the security page.
    $this->actingAs($user)->withSession($session)->get('/dashboard')->assertRedirect('/settings/security');

    $secret = decrypt($user->two_factor_secret);
    $this->actingAs($user)->withSession($session)->get('/settings/security')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Settings/Security')
            ->where('twoFactor.pending', true)
            ->where('twoFactor.secret', $secret)
            ->where('twoFactor.recoveryCodes', null)
            ->has('twoFactor.qrCode'));

    $this->actingAs($user)->withSession($session)
        ->post('/user/confirmed-two-factor-authentication', ['code' => '000000'])
        ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', ['code']);
    expect($user->refresh()->hasConfirmedTwoFactor())->toBeFalse();

    $this->actingAs($user)->withSession($session)
        ->post('/user/confirmed-two-factor-authentication', ['code' => totpFor($secret)])
        ->assertSessionHasNoErrors();
    expect($user->refresh()->hasConfirmedTwoFactor())->toBeTrue();

    $this->actingAs($user)->get('/dashboard')->assertOk();
    expect(AuditLog::query()->where('event', AuditEvent::TWO_FACTOR_CONFIRMED)->where('actor_user_id', $user->id)->exists())->toBeTrue();
});

it('shows recovery codes only right after they were generated', function () {
    $user = User::factory()->withTwoFactor()->create();
    $session = confirmedPassword();

    $this->actingAs($user)->withSession($session)->get('/settings/security')->assertOk()
        ->assertInertia(fn ($page) => $page->where('twoFactor.confirmed', true)
            ->where('twoFactor.recoveryCodes', null)
            ->where('twoFactor.secret', null)
            ->where('twoFactor.qrCode', null));

    $this->actingAs($user)->withSession($session)->post('/user/two-factor-recovery-codes')->assertRedirect();
    $codes = $user->refresh()->recoveryCodes();
    expect($codes)->toHaveCount(8)->not->toContain('testcode-0001');

    $this->actingAs($user)->withSession([...$session, 'status' => 'recovery-codes-generated'])->get('/settings/security')
        ->assertInertia(fn ($page) => $page->where('twoFactor.recoveryCodes', $codes));
});

it('never shares the secret or recovery codes with every page', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertDontSee(UserFactory::TEST_TWO_FACTOR_SECRET)
        ->assertDontSee('testcode-0001');
});

it('asks for the second step at login and only signs in with a valid code', function () {
    $user = User::factory()->withTwoFactor()->create(['password' => 'een-lang-wachtwoord']);

    $this->post('/login', ['email' => $user->email, 'password' => 'een-lang-wachtwoord'])
        ->assertRedirect('/two-factor-challenge');
    $this->assertGuest();
    $this->get('/two-factor-challenge')->assertOk()
        ->assertInertia(fn ($page) => $page->component('Auth/TwoFactorChallenge'));

    $this->post('/two-factor-challenge', ['code' => '123456'])->assertSessionHasErrors('code');
    $this->assertGuest();
    expect(AuditLog::query()->where('event', AuditEvent::TWO_FACTOR_FAILED)->count())->toBe(1);

    $this->post('/two-factor-challenge', ['code' => totpFor(UserFactory::TEST_TWO_FACTOR_SECRET)])
        ->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
});

it('accepts a recovery code once', function () {
    $user = User::factory()->withTwoFactor()->create(['password' => 'een-lang-wachtwoord']);

    $this->post('/login', ['email' => $user->email, 'password' => 'een-lang-wachtwoord']);
    $this->post('/two-factor-challenge', ['recovery_code' => 'testcode-0001'])->assertRedirect('/dashboard');
    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->recoveryCodes())->not->toContain('testcode-0001');
    expect(AuditLog::query()->where('event', AuditEvent::TWO_FACTOR_RECOVERY_CODE_USED)->count())->toBe(1);

    $this->post('/logout');
    $this->post('/login', ['email' => $user->email, 'password' => 'een-lang-wachtwoord']);
    $this->post('/two-factor-challenge', ['recovery_code' => 'testcode-0001'])->assertSessionHasErrors('recovery_code');
    $this->assertGuest();
});

it('cannot skip the second step by opening pages directly', function () {
    $user = User::factory()->withTwoFactor()->create(['password' => 'een-lang-wachtwoord']);

    $this->post('/login', ['email' => $user->email, 'password' => 'een-lang-wachtwoord']);
    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('rate limits the second step', function () {
    $user = User::factory()->withTwoFactor()->create(['password' => 'een-lang-wachtwoord']);
    $this->post('/login', ['email' => $user->email, 'password' => 'een-lang-wachtwoord']);

    foreach (range(1, 5) as $attempt) {
        $this->post('/two-factor-challenge', ['code' => '000000'])->assertSessionHasErrors('code');
    }

    $this->post('/two-factor-challenge', ['code' => totpFor(UserFactory::TEST_TWO_FACTOR_SECRET)])->assertTooManyRequests();
    $this->assertGuest();
});

it('does not let owners and admins switch two-factor authentication off', function () {
    $user = memberOf(Organization::factory()->create(), OrganizationRole::Admin);

    $this->actingAs($user)->withSession(confirmedPassword())
        ->delete('/user/two-factor-authentication')
        ->assertSessionHasErrorsIn('disableTwoFactorAuthentication', ['two_factor']);

    expect($user->refresh()->hasConfirmedTwoFactor())->toBeTrue();
});

it('lets other users switch two-factor authentication off, with a recent password', function () {
    $user = User::factory()->withTwoFactor()->create();

    $this->actingAs($user)->delete('/user/two-factor-authentication')->assertRedirect('/user/confirm-password');
    expect($user->refresh()->hasConfirmedTwoFactor())->toBeTrue();

    $this->actingAs($user)->withSession(confirmedPassword())->delete('/user/two-factor-authentication')->assertRedirect();
    expect($user->refresh()->hasConfirmedTwoFactor())->toBeFalse()
        ->and(AuditLog::query()->where('event', AuditEvent::TWO_FACTOR_DISABLED)->count())->toBe(1);
});

it('requires two-factor authentication on the next request after a promotion to admin', function () {
    $organization = Organization::factory()->create();
    $manager = memberOf($organization, OrganizationRole::Manager);
    $this->actingAs($manager)->get('/dashboard')->assertOk();

    OrganizationMember::query()->where('user_id', $manager->id)->update(['role' => OrganizationRole::Admin->value]);

    $this->actingAs($manager)->get('/dashboard')->assertRedirect('/settings/security');
});

it('requires two-factor authentication right after creating an organization', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/organizations', ['name' => 'Testbedrijf'])->assertRedirect();
    $this->actingAs($user)->get('/dashboard')->assertRedirect('/settings/security');
});
