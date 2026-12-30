<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetLinkNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $resetUrl,
        private readonly int $expiresInMinutes = 60,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Réinitialisation de votre mot de passe — GestTontine')
            ->greeting('Bonjour,')
            ->line('Nous avons reçu une demande de réinitialisation de mot de passe pour votre compte GestTontine.')
            ->line('Votre mot de passe actuel reste inchangé tant que vous n’avez pas validé ce lien.')
            ->action('Réinitialiser mon mot de passe', $this->resetUrl)
            ->line("Ce lien est à usage unique et expirera dans {$this->expiresInMinutes} minutes.")
            ->line('Si vous n’êtes pas à l’origine de cette demande, vous pouvez ignorer cet e-mail en toute sécurité.');
    }
}
