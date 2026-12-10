<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Events\Dispatcher;

/**
 * Audits authentication events. Attempted e-mail addresses and credentials are never stored.
 */
class RecordAuthenticationEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handleLogin(Login $event): void
    {
        $this->audit->record(AuditEvent::LOGIN, actor: $this->user($event->user));
    }

    public function handleFailed(Failed $event): void
    {
        // When the account exists, record it as the subject (target) of the failed attempt.
        $this->audit->record(AuditEvent::LOGIN_FAILED, subject: $this->user($event->user));
    }

    public function handleLockout(Lockout $event): void
    {
        $this->audit->record(AuditEvent::LOGIN_LOCKOUT);
    }

    public function handleLogout(Logout $event): void
    {
        $this->audit->record(AuditEvent::LOGOUT, actor: $this->user($event->user));
    }

    public function handleRegistered(Registered $event): void
    {
        $this->audit->record(AuditEvent::REGISTERED, actor: $this->user($event->user));
    }

    public function handleVerified(Verified $event): void
    {
        $user = $event->user instanceof User ? $event->user : null;
        $this->audit->record(AuditEvent::EMAIL_VERIFIED, actor: $user);
    }

    public function handlePasswordReset(PasswordReset $event): void
    {
        $this->audit->record(AuditEvent::PASSWORD_RESET, actor: $this->user($event->user));
    }

    private function user(mixed $user): ?User
    {
        return $user instanceof User ? $user : null;
    }

    /**
     * @return array<class-string, string>
     */
    public function subscribe(Dispatcher $events): array
    {
        return [
            Login::class => 'handleLogin',
            Failed::class => 'handleFailed',
            Lockout::class => 'handleLockout',
            Logout::class => 'handleLogout',
            Registered::class => 'handleRegistered',
            Verified::class => 'handleVerified',
            PasswordReset::class => 'handlePasswordReset',
        ];
    }
}
