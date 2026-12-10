<?php

namespace App\Domain\Marketing\Notifications;

use App\Models\DemoRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells the sales address that someone asked for a demo (ADR 0018). The queued job is encrypted:
 * it carries the prospect's contact details.
 */
class DemoRequestReceived extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly DemoRequest $demoRequest) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $request = $this->demoRequest;

        $mail = (new MailMessage)
            ->subject('Nieuwe demo-aanvraag: '.$request->company)
            ->replyTo($request->email, $request->name)
            ->line('Via de website vroeg iemand een demo aan.')
            ->line('Naam: '.$request->name)
            ->line('Bedrijf: '.$request->company)
            ->line('E-mail: '.$request->email)
            ->line('Telefoon: '.($request->phone ?? '-'))
            ->line('Activiteit: '.$request->sector->label());

        if ($request->message !== null) {
            $mail->line('Bericht:')->line($request->message);
        }

        return $mail;
    }
}
