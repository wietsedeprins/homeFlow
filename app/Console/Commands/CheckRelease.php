<?php

namespace App\Console\Commands;

use App\Domain\Operations\ReleaseCheck;
use Illuminate\Console\Command;

class CheckRelease extends Command
{
    protected $signature = 'homeflow:release-check';

    protected $description = 'Controleer de configuratie van staging/productie vóór een release (ADR 0015); wijzigt niets';

    public function handle(ReleaseCheck $check): int
    {
        $results = $check->results();

        $this->table(
            ['', 'Controle', 'Actie'],
            array_map(fn (array $result) => [$result['ok'] ? '✅' : '❌', $result['check'], $result['ok'] ? '' : $result['advice']], $results),
        );

        $failed = count(array_filter($results, fn (array $result) => ! $result['ok']));

        if ($failed > 0) {
            $this->error("{$failed} controle(s) niet in orde: niet releasen.");

            return self::FAILURE;
        }

        $this->info('Configuratie in orde.');

        return self::SUCCESS;
    }
}
