<?php

namespace App\Console\Commands;

use App\Domain\Operations\Actions\VerifyBackup;
use Illuminate\Console\Command;
use Throwable;

class VerifyBackupCommand extends Command
{
    protected $signature = 'homeflow:backup-verify
        {--identity= : Pad naar de age-sleutel (privé), bv. /run/secrets/homeflow-backup.key}
        {--file= : Een specifieke back-up (standaard de nieuwste)}';

    protected $description = 'Hersteltest: zet een back-up terug in een tijdelijke database, vergelijk en ruim op (ADR 0015)';

    public function handle(VerifyBackup $verify): int
    {
        if (app()->isProduction()) {
            // The private key must never be on the production server.
            $this->error('Voer de hersteltest uit op staging of lokaal, niet in productie.');

            return self::INVALID;
        }

        $identity = $this->option('identity');
        $file = $this->option('file');

        if (! is_string($identity) || $identity === '') {
            $this->error('Geef de age-sleutel mee met --identity=<pad>.');

            return self::INVALID;
        }

        try {
            $run = $verify->handle($identity, is_string($file) && $file !== '' ? $file : null);
        } catch (Throwable $exception) {
            $this->error('Hersteltest mislukt: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Hersteltest geslaagd voor {$run->file}.");

        $rows = [];

        foreach ((array) ($run->details['tables'] ?? []) as $table => $count) {
            $rows[] = [$table, data_get($count, 'backup'), data_get($count, 'live')];
        }

        $this->table(['Tabel', 'In back-up', 'Nu'], $rows);

        return self::SUCCESS;
    }
}
