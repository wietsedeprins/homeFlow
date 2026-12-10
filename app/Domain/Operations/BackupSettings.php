<?php

namespace App\Domain\Operations;

/** Typed access to config/homeflow.php "backup" (ADR 0015). */
final class BackupSettings
{
    public const DISK = 'backups';

    public const DIRECTORY = 'database';

    /** The age public key backups are encrypted for. Empty: backups are disabled. */
    public static function recipient(): string
    {
        return trim(config()->string('homeflow.backup.age_recipient', ''));
    }

    public static function enabled(): bool
    {
        return self::recipient() !== '';
    }

    public static function retentionDays(): int
    {
        return config()->integer('homeflow.backup.retention_days');
    }

    /** Monitoring fails when the last successful backup is older than this. */
    public static function maxAgeHours(): int
    {
        return config()->integer('homeflow.backup.max_age_hours');
    }
}
