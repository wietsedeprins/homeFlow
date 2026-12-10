<?php

namespace App\Domain\Maintenance\Notifications;

use App\Models\MaintenanceTask;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Reminder to an owner (ADR 0011): upcoming or overdue. Names the property and the plan, not the
 * address. No legal claims: the frequency is the one the user chose.
 */
class MaintenanceReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly MaintenanceTask $task,
        public readonly bool $overdue,
    ) {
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
        $task = $this->task;
        $plan = $task->plan;
        $property = $task->property->name;
        $date = $task->due_on->format('d/m/Y');
        $url = route('properties.maintenance-tasks.show', [$task->property_id, $task->id]);

        $mail = (new MailMessage)
            ->subject($this->overdue ? "Onderhoud te laat: {$plan->title}" : "Onderhoud gepland: {$plan->title}")
            ->greeting('Hallo!');

        $mail = $this->overdue
            ? $mail->line("Het onderhoud \"{$plan->title}\" voor {$property} was gepland op {$date} en is nog niet als uitgevoerd gemarkeerd.")
            : $mail->line("Het onderhoud \"{$plan->title}\" voor {$property} staat gepland op {$date}.");

        return $mail
            ->action('Onderhoud bekijken', $url)
            ->line('Je ontvangt deze herinnering omdat je eigenaar bent van deze woning op HomeFlow. De frequentie is ingesteld in het onderhoudsplan.');
    }
}
