<?php

namespace App\Domain\WorkOrders\Notifications;

use App\Models\WorkOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the owners when a work order is completed (PRD flow 6.3, step 7). Names the company, the
 * work order and the property, not the address, the technician or the internal notes.
 */
class WorkOrderCompletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly WorkOrder $workOrder)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $workOrder = $this->workOrder;
        $company = $workOrder->organization->name;
        $property = $workOrder->property->name;

        return (new MailMessage)
            ->subject("Werkorder uitgevoerd: {$workOrder->title}")
            ->greeting('Hallo!')
            ->line("{$company} heeft de werkorder \"{$workOrder->title}\" ({$workOrder->reference()}) voor {$property} als uitgevoerd gemarkeerd.")
            ->action('Werkorder bekijken', route('work-orders.show', $workOrder))
            ->line('Je ontvangt dit bericht omdat je eigenaar bent van deze woning op HomeFlow.');
    }
}
