<?php

namespace App\Domain\Identity\Listeners;

use App\Models\User;
use App\Support\Audit\AuditEvent;
use App\Support\Audit\AuditLogger;
use Illuminate\Events\Dispatcher;
use Laravel\Fortify\Events\RecoveryCodeReplaced;
use Laravel\Fortify\Events\RecoveryCodesGenerated;
use Laravel\Fortify\Events\TwoFactorAuthenticationConfirmed;
use Laravel\Fortify\Events\TwoFactorAuthenticationDisabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationEnabled;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;

/**
 * Audit trail for two-factor authentication (SECURITY.md §7). Never logs codes or secrets.
 * A failed second step is logged so repeated guessing is visible.
 */
class AuditTwoFactorEvents
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function subscribe(Dispatcher $events): void
    {
        $events->listen(TwoFactorAuthenticationEnabled::class, fn (TwoFactorAuthenticationEnabled $event) => $this->log(AuditEvent::TWO_FACTOR_ENABLED, $event->user));
        $events->listen(TwoFactorAuthenticationConfirmed::class, fn (TwoFactorAuthenticationConfirmed $event) => $this->log(AuditEvent::TWO_FACTOR_CONFIRMED, $event->user));
        $events->listen(TwoFactorAuthenticationDisabled::class, fn (TwoFactorAuthenticationDisabled $event) => $this->log(AuditEvent::TWO_FACTOR_DISABLED, $event->user));
        $events->listen(RecoveryCodesGenerated::class, fn (RecoveryCodesGenerated $event) => $this->log(AuditEvent::TWO_FACTOR_RECOVERY_CODES_GENERATED, $event->user));
        $events->listen(RecoveryCodeReplaced::class, fn (RecoveryCodeReplaced $event) => $this->log(AuditEvent::TWO_FACTOR_RECOVERY_CODE_USED, $event->user));
        $events->listen(TwoFactorAuthenticationFailed::class, fn (TwoFactorAuthenticationFailed $event) => $this->log(AuditEvent::TWO_FACTOR_FAILED, $event->user));
    }

    private function log(string $event, mixed $user): void
    {
        if ($user instanceof User) {
            $this->audit->record($event, actor: $user, subject: $user);
        }
    }
}
