<?php

namespace App\Notifications;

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
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirmez votre tentative de connexion - Tontine')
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
