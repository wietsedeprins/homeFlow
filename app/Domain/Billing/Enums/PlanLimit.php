<?php

namespace App\Domain\Billing\Enums;

/**
 * Limits a plan can set (plan_features.key). The values live in the database (BILL-002);
 * a plan without a row for a key has no limit on it.
 */
enum PlanLimit: string
{
    /** Active members plus open invitations. */
    case Members = 'members';
    /** Properties the organization has an active grant on (shared or registered). */
    case Properties = 'properties';
    /** Bytes of documents the organization uploaded and that are not purged. */
    case StorageBytes = 'storage_bytes';

    public function label(): string
    {
        return match ($this) {
            self::Members => 'Medewerkers',
            self::Properties => 'Woningen',
            self::StorageBytes => 'Opslag documenten',
        };
    }

    public function exceededMessage(): string
    {
        return match ($this) {
            self::Members => 'Je abonnement laat geen extra medewerkers toe. Kies een groter abonnement of verwijder eerst iemand.',
            self::Properties => 'Je abonnement laat geen extra woningen toe. Kies een groter abonnement.',
            self::StorageBytes => 'De opslag van je abonnement is vol. Kies een groter abonnement of archiveer en verwijder oude documenten.',
        };
    }
}
