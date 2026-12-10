<?php

namespace App\Domain\Organizations\Notifications;

use App\Models\OrganizationInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent through the queue. The job payload is encrypted because it carries the plain token,
 * which is stored nowhere else.
 */
class OrganizationInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly OrganizationInvitation $invitation,
        private readonly string $plainToken,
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
        $invitation = $this->invitation;
        $organization = $invitation->organization->name;
        $inviter = $invitation->invitedBy?->name;

        return (new MailMessage)
            ->subject("Uitnodiging voor {$organization} op HomeFlow")
            ->greeting('Hallo!')
            ->line($inviter !== null
                ? "{$inviter} nodigt je uit om lid te worden van {$organization} op HomeFlow, als {$invitation->role->label()}."
                : "Je bent uitgenodigd om lid te worden van {$organization} op HomeFlow, als {$invitation->role->label()}.")
            ->action('Uitnodiging bekijken', route('invitations.show', ['token' => $this->plainToken]))
            ->line('Deze uitnodiging verloopt op '.$invitation->expires_at->timezone('Europe/Brussels')->format('d/m/Y \o\m H:i').'.')
            ->line('Verwachtte je deze uitnodiging niet? Dan kan je deze e-mail negeren.');
    }
}
