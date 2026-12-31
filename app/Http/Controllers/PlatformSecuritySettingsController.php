<?php

namespace App\Http\Controllers;

use App\Mail\PlatformTestEmail;
use App\Services\PlatformSecuritySettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Association\Models\AuditLog;

/**
 * Configuration de securite des comptes et des e-mails, reservee au
 * Super Administrateur. Les reglages sont centralises et bornes cote serveur.
 */
class PlatformSecuritySettingsController extends Controller
{
    public function __construct(private readonly PlatformSecuritySettingsService $settings) {}

    private function authorizeSuperAdmin(Request $request): void
    {
        $user = $request->user('web');
        if ($user && $user->isSuperAdmin()) {
            return;
        }
        if ($user && $user->isPlatformAdmin() && $user->hasPermission('gerer_securite_emails_plateforme')) {
            return;
        }
        abort(403, 'La configuration de securite est reservee au Super Administrateur ou a un compte habilite.');
    }

    private function journaliser(Request $request, string $action, array $valeurs = []): void
    {
        AuditLog::create([
            'association_id' => null,
            'user_id' => $request->user('web')->id,
            'action' => $action,
            'model_type' => 'ParametrePlateforme',
            'model_id' => null,
            'nouvelles_valeurs' => $valeurs,
            'ip_address' => $request->ip(),
        ]);
    }

    public function index(Request $request): Response
    {
        $this->authorizeSuperAdmin($request);

        return Inertia::render('SuperAdmin/SecuriteComptesEmails/Index', [
            'definitionsDurees' => PlatformSecuritySettingsService::DUREES,
            'durees' => $this->settings->toutesLesDurees(),
            'definitionsLimites' => PlatformSecuritySettingsService::LIMITES,
            'limites' => $this->settings->toutesLesLimites(),
            'modeles' => $this->settings->tousLesModeles(),
            'parametresEnvoi' => $this->settings->parametresEnvoi(),
        ]);
    }

    public function updateLimits(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validation = [];
        foreach (array_keys(PlatformSecuritySettingsService::LIMITES) as $cle) {
            $validation[$cle] = ['sometimes', 'required', 'integer'];
        }
        $validated = $request->validate($validation);

        $appliquees = [];
        foreach ($validated as $cle => $valeur) {
            $appliquees[$cle] = $this->settings->definirLimite($cle, (int) $valeur);
        }

        $this->journaliser($request, 'securite.limites.mise_a_jour', $appliquees);

        return back()->with('success', 'Limites de tentatives mises à jour.');
    }

    public function updateDurations(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        // Les bornes sont appliquees par le service (derrive de la configuration
        // centralisee) afin qu'une valeur hors limites soit ramenee a la limite
        // serveur au lieu de faire echouer toute la mise a jour.
        $validation = [];
        foreach (array_keys(PlatformSecuritySettingsService::DUREES) as $cle) {
            $validation[$cle] = ['sometimes', 'required', 'integer'];
        }
        $validated = $request->validate($validation);

        $appliquees = [];
        foreach ($validated as $cle => $valeur) {
            $appliquees[$cle] = $this->settings->definirDuree($cle, (int) $valeur);
        }

        $this->journaliser($request, 'securite.durees.mise_a_jour', $appliquees);

        return back()->with('success', 'Durees de validite mises a jour. Elles s\'appliquent aux nouveaux codes et liens.');
    }

    public function updateTemplate(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        $validated = $request->validate([
            'cle' => ['required', 'string'],
            'sujet' => ['required', 'string', 'max:200'],
            'corps' => ['required', 'string', 'max:6000'],
        ]);

        try {
            $this->settings->enregistrerModele($validated['cle'], $validated['sujet'], $validated['corps']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['modele' => $exception->getMessage()])->withInput();
        }

        $this->journaliser($request, 'securite.modele_email.mise_a_jour', ['cle' => $validated['cle']]);

        return back()->with('success', 'Modele d\'e-mail enregistre.');
    }

    public function restoreTemplate(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $validated = $request->validate(['cle' => ['required', 'string']]);

        try {
            $this->settings->restaurerModele($validated['cle']);
        } catch (\InvalidArgumentException $exception) {
            return back()->withErrors(['modele' => $exception->getMessage()]);
        }

        $this->journaliser($request, 'securite.modele_email.restoration', ['cle' => $validated['cle']]);

        return back()->with('success', 'Modele d\'e-mail restaure aux valeurs par defaut.');
    }

    public function previewTemplate(Request $request): JsonResponse
    {
        $this->authorizeSuperAdmin($request);
        $validated = $request->validate([
            'cle' => ['required', 'string'],
            'sujet' => ['sometimes', 'string', 'max:200'],
            'corps' => ['sometimes', 'string', 'max:6000'],
        ]);

        try {
            $modele = $this->settings->modele($validated['cle']);
            $rendu = $this->settings->validerEtRendre(
                $validated['cle'],
                $validated['sujet'] ?? $modele['sujet'],
                $validated['corps'] ?? $modele['corps'],
                $this->exemples($validated['cle']),
            );
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($rendu);
    }

    public function sendTestMail(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);

        if (! $this->settings->envoiEmailActif()) {
            return back()->with('error', 'L\'envoi d\'e-mails est desactive dans les parametres d\'envoi.');
        }

        $destinataire = $request->user('web')->email;
        try {
            Mail::to($destinataire)->send(new PlatformTestEmail);
        } catch (\Throwable) {
            return back()->with('error', 'L\'envoi du mail de test a echoue. Verifiez la configuration serveur.');
        }

        $this->journaliser($request, 'securite.email.test_envoi', ['destinataire' => 'compte_super_admin']);

        return back()->with('success', 'Un e-mail de test a ete envoye a votre adresse.');
    }

    public function updateEnvoiActif(Request $request): RedirectResponse
    {
        $this->authorizeSuperAdmin($request);
        $validated = $request->validate(['envoi_actif' => ['required', 'boolean']]);
        $actif = (bool) $validated['envoi_actif'];
        $this->settings->definirEnvoiEmailActif($actif);

        $this->journaliser($request, 'securite.envoi_email.bascule', ['envoi_actif' => $actif]);

        return back()->with('success', $actif ? 'Envoi des e-mails active.' : 'Envoi des e-mails desactive.');
    }

    /** @return array<string, string> */
    private function exemples(string $cle): array
    {
        return match ($cle) {
            'mfa_login_approval' => [
                'nom' => 'Utilisateur Exemple',
                'email' => 'utilisateur@exemple.test',
                'code' => '482913',
                'duree_minutes' => '10',
                'ip' => '192.0.2.10',
                'date' => '31/12/2026 09:00',
            ],
            'temporary_password' => [
                'nom' => 'Utilisateur Exemple',
                'mot_de_passe_temporaire' => 'EXEMPLE-TEMP-1234!',
                'url_connexion' => url('/login'),
            ],
            'identity_confirmation' => [
                'message' => 'Vous avez demande une confirmation d\'identite sur GestTontine.',
                'libelle_action' => 'Confirmer la demande',
                'lien_confirmation' => url('/mes-associations'),
            ],
            default => [],
        };
    }
}
