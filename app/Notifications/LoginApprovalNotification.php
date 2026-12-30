<?php

namespace App\Notifications;

use App\Services\PlatformSecuritySettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginApprovalNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $accountName,
        private readonly string $accountEmail,
        private readonly ?string $ipAddress,
        private readonly ?string $userAgent,
        private readonly string $requestedAt,
        private readonly string $approveUrl,
        private readonly string $denyUrl,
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
        $modele = $settings->modele('mfa_login_approval');
        $rendu = $settings->rendreModele('mfa_login_approval', [
            'nom' => $this->accountName,
            'email' => $this->accountEmail,
            'ip' => $this->ipAddress ?: 'non disponible',
            'date' => $this->requestedAt,
            'url_approbation' => $this->approveUrl,
            'url_refus' => $this->denyUrl,
        ]);

        if ($modele['personnalise']) {
            return (new MailMessage)
                ->subject($rendu['sujet'])
                ->line($rendu['corps']);
        }

        return (new MailMessage)
            ->subject($rendu['sujet'])
            ->markdown('emails.mfa-login-approval', [
                'accountName' => $this->accountName,
                'accountEmail' => $this->accountEmail,
                'ipAddress' => $this->ipAddress ?: 'non disponible',
                'userAgent' => $this->userAgent ?: 'non disponible',
                'requestedAt' => $this->requestedAt,
                'approveUrl' => $this->approveUrl,
                'denyUrl' => $this->denyUrl,
            ]);
    }
}
