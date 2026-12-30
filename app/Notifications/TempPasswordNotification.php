<?php

namespace App\Notifications;

use App\Services\PlatformSecuritySettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TempPasswordNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly string $tempPassword) {}

    public function via(object $notifiable): array
    {
        if (! app(PlatformSecuritySettingsService::class)->envoiEmailActif()) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $name = $notifiable->name
            ?? trim(($notifiable->member?->prenom ?? '').' '.($notifiable->member?->nom ?? ''));
        $name = $name !== '' ? $name : ($notifiable->login ?? 'utilisateur');

        $settings = app(PlatformSecuritySettingsService::class);
        $modele = $settings->modele('temporary_password');
        $rendu = $settings->rendreModele('temporary_password', [
            'nom' => $name,
            'mot_de_passe_temporaire' => $this->tempPassword,
            'url_connexion' => url('/login'),
        ]);

        if ($modele['personnalise']) {
            return (new MailMessage)
                ->subject($rendu['sujet'])
                ->line($rendu['corps']);
        }

        return (new MailMessage)
            ->subject($rendu['sujet'])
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
