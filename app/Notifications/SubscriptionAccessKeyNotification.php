<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SubscriptionAccessKeyNotification extends Notification
{
    use Queueable;

    public string $accessKey;

    public function __construct(string $accessKey)
    {
        $this->accessKey = $accessKey;
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Votre clé d\'activation GestTontine')
            ->greeting('Bonjour,')
            ->line('Votre paiement a été validé.')
            ->line('Votre clé d\'activation :')
            ->line("**{$this->accessKey}**")
            ->line('Utilisez cette clé pour créer votre association.')
            ->action('Créer mon association', url('/creer-association'))
            ->salutation('Cordialement, L\'équipe GestTontine');
    }
}
