<?php

namespace App\Domain\Properties\Notifications;

use App\Models\PropertyInvitation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued and encrypted: the job carries the plain token, which is stored nowhere else.
 * The mail names the property but not its address.
 */
class PropertyInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly PropertyInvitation $invitation,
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
        $property = $invitation->property->name;
        $inviter = $invitation->invitedBy->name ?? 'Een eigenaar';
        $role = mb_strtolower($invitation->role->label());

        return (new MailMessage)
            ->subject("Uitnodiging voor de woning {$property} op HomeFlow")
            ->greeting('Hallo!')
            ->line("{$inviter} nodigt je uit voor het woningdossier {$property} op HomeFlow, als {$role}.")
            ->action('Uitnodiging bekijken', route('property-invitations.show', ['token' => $this->plainToken]))
            ->line('Deze uitnodiging verloopt op '.$invitation->expires_at->timezone('Europe/Brussels')->format('d/m/Y \o\m H:i').'.')
            ->line('Verwachtte je deze uitnodiging niet? Dan kan je deze e-mail negeren.');
    }
}
