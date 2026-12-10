<?php

namespace App\Console\Commands;

use App\Domain\Billing\Actions\ProcessPayment;
use Illuminate\Console\Command;

class SyncBillingPayment extends Command
{
    protected $signature = 'billing:sync-payment {payment : Het id van de betaling bij de provider (tr_...)}';

    protected $description = 'Haal een betaling op bij de provider en verwerk ze, zoals de webhook (veilig om te herhalen)';

    public function handle(ProcessPayment $process): int
    {
        $id = $this->argument('payment');

        if (preg_match('/^tr_[A-Za-z0-9_]{4,64}$/', $id) !== 1) {
            $this->error('Geef een geldig betalings-id (tr_...).');

            return self::INVALID;
        }

        $this->info('Resultaat: '.$process->handle($id));

        return self::SUCCESS;
    }
}
