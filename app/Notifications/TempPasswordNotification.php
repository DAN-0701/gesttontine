<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TempPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $tempPassword) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable->name
            ?? trim(($notifiable->member?->prenom ?? '').' '.($notifiable->member?->nom ?? ''));
        $name = $name !== '' ? $name : ($notifiable->login ?? 'utilisateur');

        return (new MailMessage)
            ->subject('Votre mot de passe temporaire - Tontine')
            ->view([
                'html' => 'emails.temporary-password-html',
                'text' => 'emails.temporary-password-text',
            ], [
                'name' => $name,
                'temporaryPassword' => $this->tempPassword,
                'loginUrl' => url('/login'),
            ]);
    }
}
