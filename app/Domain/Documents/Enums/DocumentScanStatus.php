<?php

namespace App\Domain\Documents\Enums;

/**
 * Malware scan state of a document (ADR 0017). Only clean documents can be downloaded or
 * previewed; everything else stays blocked (fail-closed).
 */
enum DocumentScanStatus: string
{
    case Pending = 'pending';
    case Clean = 'clean';
    case Infected = 'infected';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Wordt gecontroleerd',
            self::Clean => 'Gecontroleerd',
            self::Infected => 'Geblokkeerd: bevat malware',
            self::Failed => 'Controle mislukt',
        };
    }

    public function allowsAccess(): bool
    {
        return $this === self::Clean;
    }
}
