<?php

namespace App\Console\Commands;

use App\Domain\Operations\Actions\CreateBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use Throwable;

class RunBackup extends Command
{
    protected $signature = 'homeflow:backup';

    protected $description = 'Maak een versleutelde databaseback-up en zet ze in de back-upopslag (ADR 0015)';

    public function handle(CreateBackup $backup): int
    {
        try {
            $run = $backup->handle();
        } catch (Throwable $exception) {
            $this->error('Back-up mislukt: '.$exception::class.'. Zie backup_runs en de applicatielog.');
            report($exception);

            return self::FAILURE;
        }

        $this->info("Back-up gemaakt: {$run->file} (".Number::fileSize((int) $run->size_bytes).').');

        return self::SUCCESS;
    }
}
