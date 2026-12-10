<?php

use App\Domain\Identity\Notifications\QueuedResetPassword;
use App\Domain\Identity\Notifications\QueuedVerifyEmail;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit\AuditEvent;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

it('registers a personal account without an organization and sends a verification mail', function () {
    Notification::fake();

    $this->post('/register', [
        'name' => 'Test Gebruiker',
        'email' => 'Nieuw@Example.TEST',
        'password' => 'een-lang-wachtwoord',
        'password_confirmation' => 'een-lang-wachtwoord',
    ])->assertRedirect('/dashboard');

    $user = User::query()->where('email', 'nieuw@example.test')->firstOrFail();

    expect($user->organizations()->count())->toBe(0)
        ->and($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, QueuedVerifyEmail::class);
    expect(AuditLog::query()->where('event', AuditEvent::REGISTERED)->count())->toBe(1);
});

it('rejects short passwords and duplicate e-mail addresses (case-insensitive)', function () {
    User::factory()->create(['email' => 'bestaat@example.test']);

    $this->post('/register', [
        'name' => 'Test',
        'email' => 'BESTAAT@example.test',
        'password' => 'kort',
        'password_confirmation' => 'kort',
    ])->assertSessionHasErrors(['email', 'password']);

    expect(User::query()->count())->toBe(1);
});

it('requires a verified e-mail address for the dashboard', function () {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get('/dashboard')->assertRedirect('/email/verify');
});

it('verifies the e-mail address through the signed link', function () {
    $user = User::factory()->unverified()->create();

    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
        'id' => $user->id,
        'hash' => sha1($user->email),
    ]);

    $this->actingAs($user)->get($url)->assertRedirect();

    expect($user->fresh()?->hasVerifiedEmail())->toBeTrue()
        ->and(AuditLog::query()->where('event', AuditEvent::EMAIL_VERIFIED)->count())->toBe(1);
});

it('logs in with a case-insensitive e-mail address and logs the event once', function () {
    $user = User::factory()->create(['email' => 'jan@example.test']);

    $this->post('/login', ['email' => 'JAN@example.test', 'password' => 'password'])
        ->assertRedirect('/dashboard');

    $this->assertAuthenticatedAs($user);
    expect(AuditLog::query()->where('event', AuditEvent::LOGIN)->where('actor_user_id', $user->id)->count())->toBe(1);
});

it('rejects a wrong password and logs the failed attempt without the password', function () {
    User::factory()->create(['email' => 'jan@example.test']);

    $this->post('/login', ['email' => 'jan@example.test', 'password' => 'fout-wachtwoord'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
    $log = AuditLog::query()->where('event', AuditEvent::LOGIN_FAILED)->sole();
    expect(json_encode($log->metadata))->not->toContain('fout-wachtwoord');
});

it('does not let a suspended user log in', function () {
    User::factory()->suspended()->create(['email' => 'geschorst@example.test']);

    $this->post('/login', ['email' => 'geschorst@example.test', 'password' => 'password'])
        ->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('signs out a user that is suspended while logged in on the next request', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->get('/dashboard')->assertOk();

    $user->forceFill(['status' => 'suspended'])->save();

    $this->get('/dashboard')->assertRedirect('/login');
    $this->assertGuest();
});

it('logs out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post('/logout')->assertRedirect('/');

    $this->assertGuest();
    expect(AuditLog::query()->where('event', AuditEvent::LOGOUT)->count())->toBe(1);
});

it('gives the same answer for known and unknown addresses on forgot-password', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'bekend@example.test']);

    $known = $this->post('/forgot-password', ['email' => 'bekend@example.test']);
    $known->assertSessionHasNoErrors();
    $knownStatus = session('status');

    $this->flushSession();

    $unknown = $this->post('/forgot-password', ['email' => 'onbekend@example.test']);
    $unknown->assertSessionHasNoErrors();

    expect(session('status'))->toBe($knownStatus)->not->toBeNull();
    Notification::assertSentTo($user, QueuedResetPassword::class);
    Notification::assertCount(1);
});

it('resets the password with a valid token', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'reset@example.test']);
    $this->post('/forgot-password', ['email' => 'reset@example.test']);

    $token = null;
    Notification::assertSentTo($user, QueuedResetPassword::class, function (QueuedResetPassword $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    $this->post('/reset-password', [
        'token' => $token,
        'email' => 'reset@example.test',
        'password' => 'nieuw-lang-wachtwoord',
        'password_confirmation' => 'nieuw-lang-wachtwoord',
    ])->assertSessionHasNoErrors()->assertRedirect('/login');

    $this->post('/login', ['email' => 'reset@example.test', 'password' => 'nieuw-lang-wachtwoord']);
    $this->assertAuthenticatedAs($user);
    expect(AuditLog::query()->where('event', AuditEvent::PASSWORD_RESET)->count())->toBe(1);
});

it('rejects a password reset with an invalid token', function () {
    User::factory()->create(['email' => 'reset@example.test']);

    $this->post('/reset-password', [
        'token' => 'ongeldig',
        'email' => 'reset@example.test',
        'password' => 'nieuw-lang-wachtwoord',
        'password_confirmation' => 'nieuw-lang-wachtwoord',
    ])->assertSessionHasErrors('email');
});

it('changes the password only with the current password', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put('/user/password', [
        'current_password' => 'fout',
        'password' => 'nieuw-lang-wachtwoord',
        'password_confirmation' => 'nieuw-lang-wachtwoord',
    ])->assertSessionHasErrorsIn('updatePassword', 'current_password');

    $this->actingAs($user)->put('/user/password', [
        'current_password' => 'password',
        'password' => 'nieuw-lang-wachtwoord',
        'password_confirmation' => 'nieuw-lang-wachtwoord',
    ])->assertSessionHasNoErrors();

    expect(AuditLog::query()->where('event', AuditEvent::PASSWORD_CHANGED)->count())->toBe(1);
});

it('requires re-verification after an e-mail change', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'oud@example.test']);

    $this->actingAs($user)->put('/user/profile-information', [
        'name' => $user->name,
        'email' => 'Nieuw@Example.test',
    ])->assertSessionHasNoErrors();

    $user->refresh();
    expect($user->email)->toBe('nieuw@example.test')
        ->and($user->hasVerifiedEmail())->toBeFalse();
    Notification::assertSentTo($user, QueuedVerifyEmail::class);
});
