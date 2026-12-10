<?php

namespace App\Domain\Access\Notifications;

use App\Models\PropertyAccessGrant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Queued and encrypted: the job carries the plain token, which is stored nowhere else.
 * The mail names the property but not its address.
 */
class AccessGrantInvitationNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly PropertyAccessGrant $grant,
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
        $grant = $this->grant;
        $owner = $grant->grantedBy->name ?? 'Een eigenaar';
        $property = $grant->property->name;
        $permission = mb_strtolower($grant->permission->label());

        $mail = (new MailMessage)
            ->subject("{$owner} deelt een woningdossier met je bedrijf op HomeFlow")
            ->greeting('Hallo!')
            ->line("{$owner} wil het woningdossier {$property} met je bedrijf delen ({$permission}).")
            ->line('Een eigenaar of beheerder van je organisatie op HomeFlow kan dit aanvaarden.')
            ->action('Uitnodiging bekijken', route('access-invitations.show', ['token' => $this->plainToken]))
            ->line('Deze uitnodiging verloopt op '.$grant->invitation_expires_at->timezone('Europe/Brussels')->format('d/m/Y \o\m H:i').'.');

        if ($grant->expires_at !== null) {
            $mail->line('De toegang stopt automatisch op '.$grant->expires_at->timezone('Europe/Brussels')->format('d/m/Y').'.');
        }

        return $mail->line('Verwachtte je deze uitnodiging niet? Dan kan je deze e-mail negeren.');
    }
}
