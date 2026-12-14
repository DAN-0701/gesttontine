<?php

namespace App\Notifications;

use App\Support\AssistanceService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Association\Models\DemandeAssistance;
use Modules\Association\Models\ParametrePlateforme;

class DemandeAssistanceNotification extends Notification
{
    use Queueable;

    public function __construct(public DemandeAssistance $demande)
    {
        $this->demande->loadMissing(['association', 'superAdmin']);
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $service = app(AssistanceService::class);

        return (new MailMessage)
            ->subject("Demande d'accès à votre association")
            ->view('emails.demande-assistance', [
                'demande' => $this->demande,
                'acceptUrl' => $service->urlConsentement($this->demande, 'accepter'),
                'refuseUrl' => $service->urlConsentement($this->demande, 'refuser'),
                'dureeHeures' => ParametrePlateforme::dureeAssistanceHeures(),
            ]);
    }
}
