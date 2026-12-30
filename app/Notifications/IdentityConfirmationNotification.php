<?php

namespace App\Notifications;

use App\Services\PlatformSecuritySettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class IdentityConfirmationNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $subject,
        private readonly string $message,
        private readonly string $actionUrl,
        private readonly string $actionLabel = 'Confirmer',
    ) {}

    public function via(object $notifiable): array
    {
        if (! app(PlatformSecuritySettingsService::class)->envoiEmailActif()) {
            return [];
        }

        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $settings = app(PlatformSecuritySettingsService::class);
        if ($settings->modele('identity_confirmation')['personnalise']) {
            $rendu = $settings->rendreModele('identity_confirmation', [
                'message' => $this->message,
                'libelle_action' => $this->actionLabel,
                'lien_confirmation' => $this->actionUrl,
            ]);

            return (new MailMessage)
                ->subject($rendu['sujet'])
                ->line($rendu['corps']);
        }

        return (new MailMessage)
            ->subject($this->subject)
            ->line($this->message)
            ->action($this->actionLabel, $this->actionUrl)
            ->line('Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail.');
    }
}
