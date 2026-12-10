<?php

namespace App\Console\Commands;

use App\Domain\Maintenance\MaintenanceReminders;
use App\Domain\Maintenance\MaintenanceScheduler;
use Illuminate\Console\Command;

class RunMaintenanceScheduler extends Command
{
    protected $signature = 'maintenance:run';

    protected $description = 'Maak ontbrekende onderhoudstaken aan en verstuur herinneringen (dagelijks; veilig om te herhalen)';

    public function handle(MaintenanceScheduler $scheduler, MaintenanceReminders $reminders): int
    {
        $created = $scheduler->generateMissing();
        $sent = $reminders->send();

        $this->info("{$created} taken aangemaakt, {$sent['upcoming']} herinneringen en {$sent['overdue']} opvolgingen verstuurd.");

        return self::SUCCESS;
    }
}
