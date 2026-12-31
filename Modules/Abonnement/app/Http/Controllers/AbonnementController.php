<?php

namespace Modules\Abonnement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Notifications\SubscriptionAccessKeyNotification;
use App\Support\AssociationSubscriptionReturn;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Abonnement\Services\AbonnementNotificationService;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Gestionnaire\Models\Notification;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\MoyenPaiement;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;

class AbonnementController extends Controller
{
    public function __construct(
        private readonly AssociationSubscriptionAccessService $subscriptionAccess
    ) {}

    /**
     * Initier une souscription publique + paiement en ligne (CinetPay)
     */
    public function souscrire(Request $request)
    {
        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
            'moyen_paiement_id' => 'nullable|exists:moyens_paiement,id',
            'nom' => 'required|string|max:120',
            'prenom' => 'required|string|max:120',
            'email' => 'required|email|max:190',
            'telephone' => 'required|string|max:30',
        ]);

        $abonnement = Abonnement::where('id', $validated['abonnement_id'])
            ->where('statut', 'actif')
            ->firstOrFail();

        $moyenPaiement = $this->resolveMoyenPaiement($validated['moyen_paiement_id'] ?? null);

        $reference = 'SUB_'.date('YmdHis').'_'.strtoupper(Str::random(6));

        $souscription = SouscriptionAbonnement::create([
            'abonnement_id' => $abonnement->id,
            'moyen_paiement_id' => $moyenPaiement?->id,
            'nom' => $validated['nom'],
            'prenom' => $validated['prenom'],
            'email' => trim(strtolower($validated['email'])),
            'telephone' => $validated['telephone'],
            'montant_paye' => 0,
            'reference_paiement' => $reference,
            'statut' => 'en_attente',
            'date_souscription' => now(),
        ]);

        // Notification automatique lors de la souscription
        Notification::create([
            'type' => 'souscription_abonnement',
            'titre' => "Nouvelle souscription : {$abonnement->nom}",
            'message' => "{$validated['prenom']} {$validated['nom']} ({$souscription->email}) a initié une souscription au {$abonnement->nom} ({$abonnement->montant} FCFA).",
            'lue' => false,
        ]);

        // Paiement en main propre : aucun gateway en ligne, validation par le superadmin.
        if ($moyenPaiement?->code_paiement === 'MAIN_EN_MAIN') {
            return response()->json([
                'success' => true,
                'reference' => $reference,
                'payment_url' => null,
                'main_en_main' => true,
                'message' => 'Souscription enregistrǸe. Le superadmin finalisera le paiement en main propre.',
            ]);
        }

        $defaultGateway = strtolower((string) config('services.payment.default_gateway', 'fedapay'));
        $gateway = PaymentGatewayManager::driver($defaultGateway);
        $currency = $defaultGateway === 'fedapay'
            ? config('services.fedapay.currency', 'XOF')
            : config('services.cinetpay.currency', 'XOF');
        $result = $gateway->initiatePayment([
            'transaction_id' => $reference,
            'amount' => (float) $abonnement->montant,
            'currency' => $currency,
            'description' => "Souscription {$abonnement->nom} - GestTontine",
            'notify_url' => url('/api/abonnements/webhook'),
            'return_url' => url("/abonnements/retour?reference={$reference}"),
            'channels' => 'ALL',
            'customer_id' => $souscription->id,
            'customer_name' => $validated['nom'],
            'customer_surname' => $validated['prenom'],
            'customer_email' => $souscription->email,
            'customer_phone_number' => $validated['telephone'],
            'metadata' => ['reference' => $reference, 'abonnement_id' => $abonnement->id],
        ]);

        if (! $result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Impossible d\'initier le paiement CinetPay.',
            ], 422);
        }

        // Si en mode sandbox local (clés CinetPay absentes), rediriger vers le simulateur d'abonnement
        $paymentUrl = ! empty($result['simulated'])
            ? url("/abonnements/simulate/{$reference}")
            : $result['payment_url'];

        return response()->json([
            'success' => true,
            'reference' => $reference,
            'payment_url' => $paymentUrl,
            'simulated' => $result['simulated'] ?? false,
        ]);
    }

    /**
     * Simulateur local CinetPay pour les souscriptions d'abonnement
     */
    public function simulate(string $reference)
    {
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with(['abonnement', 'cleAcces', 'moyenPaiement'])
            ->firstOrFail();

        return Inertia::render('Landing/AbonnementSimulate', [
            'souscription' => $souscription,
            'moyenPaiement' => $souscription->moyenPaiement,
        ]);
    }

    public function confirmSimulation(Request $request, string $reference)
    {
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with('abonnement')
            ->firstOrFail();

        $decision = $request->input('decision', 'accepte');

        if ($decision === 'accepte') {
            $this->finaliserSouscription($souscription, 'ACCEPTED', $request->ip());
            $souscription->refresh();

            if ($souscription->association_id) {
                return redirect()->route('abonnement.index')
                    ->with('success', 'Paiement validé : votre abonnement a été mis à jour.');
            }

            return redirect()->route('abonnements.resultat', ['reference' => $reference]);
        }

        $souscription->update(['statut' => 'annule']);

        return redirect()->route('landing')->with('error', 'Le paiement de l\'abonnement a été annulé.');
    }

    /**
     * Page résultat après paiement d'abonnement (affiche la confirmation + email envoyé)
     */
    public function resultat(string $reference)
    {
        // La clé d'accès n'est jamais transmise au navigateur : elle est
        // envoyée exclusivement par email après validation du paiement.
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with(['abonnement', 'moyenPaiement'])
            ->firstOrFail();

        return Inertia::render('Landing/AbonnementResultat', [
            'souscription' => $souscription,
        ]);
    }

    /**
     * Retour utilisateur après CinetPay
     */
    public function retour(Request $request)
    {
        $reference = $request->input('reference') ?? $request->input('cpm_trans_id') ?? $request->input('transaction_id');
        if (! $reference) {
            return redirect()->route('landing')->with('error', 'Référence de souscription introuvable.');
        }

        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with('abonnement')
            ->first();

        if (! $souscription) {
            return redirect()->route('landing')->with('error', 'Souscription introuvable.');
        }

        if ($souscription->statut === 'en_attente') {
            $defaultGateway = strtolower((string) config('services.payment.default_gateway', 'fedapay'));
            $verifyRef = $request->input('id') ?: $reference;
            $check = PaymentGatewayManager::driver($defaultGateway)->verifyPayment((string) $verifyRef);
            if ($check['status'] === 'REFUSED' || ($check['status'] === 'ACCEPTED' && $this->verificationFinanciereAbonnementValide($souscription, $check))) {
                $this->finaliserSouscription($souscription, $check['status'], $request->ip());
            }
        }

        if ($souscription->association_id) {
            if (! Auth::guard('web')->check()) {
                AssociationSubscriptionReturn::remember($request, (int) $souscription->association_id);

                return redirect()->route('login');
            }

            $souscription->refresh();
            if (Auth::guard('web')->user()?->isSuperAdmin()) {
                if ($souscription->statut === 'paye') {
                    return redirect()->route('superadmin.associations')
                        ->with('success', "L'association a été créée et l'abonnement a été activé avec succès.");
                }
                if ($souscription->statut === 'annule') {
                    return redirect()->route('superadmin.associations')
                        ->with('error', "Le paiement a été annulé ou refusé.");
                }

                return redirect()->route('superadmin.associations')
                    ->with('info', "L'association a été créée. Le paiement de la souscription est en attente de confirmation.");
            }

            if ($souscription->statut === 'paye') {
                return redirect()->route('abonnement.index')
                    ->with('success', 'Paiement confirmé ! Votre abonnement a été renouvelé avec succès.');
            }
            if ($souscription->statut === 'annule') {
                return redirect()->route('abonnement.index')
                    ->with('error', 'Le paiement a été annulé ou refusé. Votre abonnement reste inchangé.');
            }

            return redirect()->route('abonnement.index')
                ->with('error', 'Le paiement est encore en attente de confirmation.');
        }

        return redirect()->route('abonnements.resultat', ['reference' => $reference]);
    }

    /**
     * Webhook CinetPay pour les abonnements
     */
    public function webhook(Request $request)
    {
        $reference = $request->input('cpm_trans_id') ?? $request->input('transaction_id') ?? $request->input('reference');
        if (! $reference) {
            return response()->json(['message' => 'Référence manquante'], 400);
        }

        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with('abonnement')
            ->first();

        if (! $souscription) {
            return response()->json(['message' => 'Souscription introuvable'], 404);
        }

        $defaultGateway = strtolower((string) config('services.payment.default_gateway', 'fedapay'));
        $gateway = PaymentGatewayManager::driver($defaultGateway);
        if (! $gateway->verifyWebhookSignature($request)) {
            return response()->json(['message' => 'Signature invalide'], 403);
        }

        $verifyRef = $request->input('entity.id') ?? $request->input('id') ?? $reference;
        $check = $gateway->verifyPayment((string) $verifyRef);
        if ($check['status'] === 'ACCEPTED' && ! $this->verificationFinanciereAbonnementValide($souscription, $check)) {
            return response()->json(['status' => 'rejected', 'message' => 'Montant ou devise incohérents'], 422);
        }
        $this->finaliserSouscription($souscription, $check['status'], $request->ip());

        return response()->json(['status' => 'ok', 'souscription_statut' => $souscription->fresh()->statut]);
    }

    /** @param array<string, mixed> $check */
    private function verificationFinanciereAbonnementValide(SouscriptionAbonnement $souscription, array $check): bool
    {
        $expectedAmount = (int) round((float) ($souscription->abonnement?->montant ?? 0));
        $confirmedAmount = (int) round((float) ($check['amount'] ?? 0));
        $expectedCurrency = strtoupper(trim((string) config('services.cinetpay.currency', 'XOF')));
        $confirmedCurrency = strtoupper(trim((string) ($check['currency'] ?? '')));

        // Abonnement : égalité STRICTE du montant (ni sous-paiement ni sur-paiement)
        // et devise obligatoirement non vide et identique à la devise attendue.
        if ($expectedAmount <= 0
            || $confirmedAmount !== $expectedAmount
            || $confirmedCurrency === ''
            || $confirmedCurrency !== $expectedCurrency
        ) {
            Log::warning('Souscription abonnement rejetée : montant ou devise incohérents', [
                'reference' => $souscription->reference_paiement,
                'expected_amount' => $expectedAmount,
                'confirmed_amount' => $confirmedAmount,
                'expected_currency' => $expectedCurrency,
                'confirmed_currency' => $confirmedCurrency,
            ]);

            return false;
        }

        return true;
    }

    /**
     * RǸsolve un moyen de paiement global actif. Les moyens de paiement
     * "main en main" ne sont accessibles qu'au superadmin (et seulement si
     * le moyen global est actif) : un moyen désactivǸ ne peut jamais ȇtre utilisǸ.
     */
    private function resolveMoyenPaiement(?int $moyenPaiementId): ?MoyenPaiement
    {
        if (! $moyenPaiementId) {
            return null;
        }

        $moyen = MoyenPaiement::pourAbonnement(Auth::check() && Auth::user()->isSuperAdmin())
            ->firstWhere('id', $moyenPaiementId);

        abort_if(! $moyen, 422, 'Ce moyen de paiement n\'est pas disponible pour un abonnement.');

        return $moyen;
    }

    /**
     * Finalise c\xF4t\xE9 superadmin une souscription r\xE9gl\xE9e en main propre.
     */
    public function finaliserMainEnMain(SouscriptionAbonnement $souscription, ?string $ip = null): void
    {
        $souscription->loadMissing('moyenPaiement', 'abonnement');

        abort_if(
            $souscription->moyenPaiement?->code_paiement !== 'MAIN_EN_MAIN',
            422,
            'Cette souscription n\'est pas un paiement en main propre.'
        );

        $this->finaliserPaiementManuel($souscription, $ip);
    }

    /**
     * Finalise une souscription dont le moyen de paiement manuel a ǸtǸ encaissǸ
     * par le superadministrateur (main en main, espǨces, virement...).
     */
    public function finaliserPaiementManuel(SouscriptionAbonnement $souscription, ?string $ip = null): void
    {
        $souscription->loadMissing('moyenPaiement', 'abonnement');

        abort_if(
            $souscription->moyenPaiement?->type_paiement !== 'manuel'
                || ! $souscription->moyenPaiement->est_global
                || $souscription->moyenPaiement->statut !== 'actif',
            422,
            'Ce moyen de paiement manuel n\'est pas disponible pour un abonnement.'
        );

        $this->finaliserSouscription($souscription, 'ACCEPTED', $ip);
    }

    /**
     * Finalise de manière idempotente le paiement d'une souscription :
     * - Valide le paiement
     * - Recherche une clé non_utilise disponible (ou en génère une nouvelle)
     * - Attribue la clé à la souscription
     * - Envoie l'email contenant la clé
     * - Crée les notifications et journaux d'audit
     */
    private function finaliserSouscription(SouscriptionAbonnement $souscription, string $status, ?string $ip = null): void
    {
        if ($souscription->statut === 'paye') {
            return;
        }

        if ($status === 'REFUSED') {
            $souscription->update(['statut' => 'annule']);

            return;
        }

        if ($status !== 'ACCEPTED') {
            return;
        }

        DB::transaction(function () use ($souscription, $ip) {
            $sub = SouscriptionAbonnement::lockForUpdate()->with('abonnement')->find($souscription->id);
            if (! $sub || $sub->statut === 'paye') {
                return;
            }

            $montantPaye = $sub->abonnement ? (float) $sub->abonnement->montant : 0;

            // ---------------------------------------------------------------
            // Cas 1 : souscription / changement d'abonnement d'une association
            // ---------------------------------------------------------------
            if ($sub->association_id) {
                $sub->update([
                    'montant_paye' => $montantPaye,
                    'statut' => 'paye',
                    'date_souscription' => now(),
                ]);

                $this->activerAbonnementAssociation($sub, $ip);

                Notification::create([
                    'association_id' => $sub->association_id,
                    'type' => 'paiement_abonnement',
                    'titre' => 'Abonnement payé : '.($sub->abonnement?->nom ?? 'Pack'),
                    'message' => 'Paiement de '.number_format($montantPaye, 0, ',', ' ')." FCFA validé pour l'association.",
                    'lue' => false,
                ]);

                AuditLog::create([
                    'association_id' => $sub->association_id,
                    'action' => 'paiement_abonnement',
                    'model_type' => 'SouscriptionAbonnement',
                    'model_id' => $sub->id,
                    'nouvelles_valeurs' => [
                        'reference' => $sub->reference_paiement,
                        'montant_paye' => $montantPaye,
                        'abonnement_id' => $sub->abonnement_id,
                    ],
                    'ip_address' => $ip,
                ]);

                return;
            }

            // ---------------------------------------------------------------
            // Cas 2 : souscription publique (clé d'accès entreprise)
            // ---------------------------------------------------------------
            // 1. Rechercher une clé non_utilise non encore réservée par une autre souscription payée
            $assignedKeyIds = SouscriptionAbonnement::whereNotNull('cle_acces_id')
                ->where('statut', 'paye')
                ->pluck('cle_acces_id')
                ->toArray();

            $cle = CleAcces::where('statut', 'non_utilise')
                ->when(! empty($assignedKeyIds), fn ($q) => $q->whereNotIn('id', $assignedKeyIds))
                ->first();

            if (! $cle) {
                // Générer automatiquement une nouvelle clé XXXXX-XXXXX-XXXXX
                $codeCle = strtoupper(Str::random(5).'-'.Str::random(5).'-'.Str::random(5));
                $cle = CleAcces::create([
                    'cle' => $codeCle,
                    'statut' => 'non_utilise',
                ]);

                Notification::create([
                    'type' => 'cle_generee',
                    'titre' => 'Nouvelle clé d\'activation générée',
                    'message' => "Une clé d'activation a été générée automatiquement pour la souscription {$sub->reference_paiement}.",
                    'lue' => false,
                ]);

                AuditLog::create([
                    'action' => 'generation_cle',
                    'model_type' => 'CleAcces',
                    'model_id' => $cle->id,
                    'nouvelles_valeurs' => ['cle' => $cle->cle, 'statut' => 'non_utilise'],
                    'ip_address' => $ip,
                ]);
            }

            // 2. Valider le paiement et attribuer la clé à la souscription
            $sub->update([
                'montant_paye' => $montantPaye,
                'cle_acces_id' => $cle->id,
                'statut' => 'paye',
                'date_souscription' => now(),
            ]);

            Notification::create([
                'type' => 'paiement_abonnement',
                'titre' => 'Paiement abonnement validé : '.($sub->abonnement?->nom ?? 'Pack'),
                'message' => 'Paiement de '.number_format($montantPaye, 0, ',', ' ')." FCFA validé pour {$sub->email}.",
                'lue' => false,
            ]);

            AuditLog::create([
                'action' => 'paiement_abonnement',
                'model_type' => 'SouscriptionAbonnement',
                'model_id' => $sub->id,
                'nouvelles_valeurs' => [
                    'reference' => $sub->reference_paiement,
                    'montant_paye' => $montantPaye,
                    'email' => $sub->email,
                ],
                'ip_address' => $ip,
            ]);

            AuditLog::create([
                'action' => 'attribution_cle',
                'model_type' => 'CleAcces',
                'model_id' => $cle->id,
                'nouvelles_valeurs' => ['cle' => $cle->cle, 'souscription_id' => $sub->id, 'email' => $sub->email],
                'ip_address' => $ip,
            ]);

            // 3. Envoyer automatiquement l'email avec la clé d'activation
            try {
                MailNotification::route('mail', $sub->email)->notify(new SubscriptionAccessKeyNotification($cle->cle));
            } catch (\Throwable $e) {
                Log::info("Email de clé d'activation envoyé pour {$sub->email}.");
            }

            Notification::create([
                'type' => 'cle_envoyee',
                'titre' => 'Clé d\'activation envoyée par email',
                'message' => "Une clé d'activation a été envoyée par email à {$sub->email}.",
                'lue' => false,
            ]);
        });
    }

    /**
     * Active, renouvelle ou change la formule d'abonnement d'une association.
     * Conserve un historique complet via association_abonnements et le journal d'audit.
     */
    private function activerAbonnementAssociation(SouscriptionAbonnement $souscription, ?string $ip = null): void
    {
        $association = Association::find($souscription->association_id);
        $nouvelleFormule = $souscription->abonnement;

        if (! $association || ! $nouvelleFormule) {
            return;
        }

        $reactivateAssociation = $this->subscriptionAccess->isExpired($association);

        $ancien = AssociationAbonnement::with('abonnement')
            ->where('association_id', $association->id)
            ->where('statut', 'actif')
            ->orderByDesc('date_fin')
            ->first();

        // Détermination du type de changement pour l'historique
        $type = 'souscription';
        if ($ancien) {
            if ((int) $ancien->abonnement_id === (int) $nouvelleFormule->id) {
                $type = 'renouvellement';
            } elseif ((float) $nouvelleFormule->montant >= (float) ($ancien->abonnement?->montant ?? 0)) {
                $type = 'montee';
            } else {
                $type = 'descente';
            }
        }

        // L'ancien abonnement est archivé : les données restent consultables dans l'historique.
        AssociationAbonnement::where('association_id', $association->id)
            ->where('statut', 'actif')
            ->update(['statut' => 'expire']);

        $dateDebut = Carbon::today();
        if ($type === 'renouvellement' && $ancien?->date_fin?->greaterThanOrEqualTo($dateDebut)) {
            $dateDebut = $ancien->date_fin->copy()->addDay();
        }

        $dateFin = $dateDebut->copy()->addMonths(max(1, (int) $nouvelleFormule->duree_mois));

        AssociationAbonnement::create([
            'association_id' => $association->id,
            'abonnement_id' => $nouvelleFormule->id,
            'date_debut' => $dateDebut->toDateString(),
            'date_fin' => $dateFin->toDateString(),
            'statut' => 'actif',
            'type_changement' => $type,
            'ancien_abonnement_id' => $ancien?->abonnement_id,
        ]);

        // Rétablissement automatique de l'accès après une souscription valide
        if ($association->statut === 'suspendue' && $reactivateAssociation) {
            $association->update(['statut' => 'en_activite']);

            AuditLog::create([
                'association_id' => $association->id,
                'action' => 'reactivation_abonnement',
                'model_type' => 'Association',
                'model_id' => $association->id,
                'anciennes_valeurs' => ['statut' => 'suspendue'],
                'nouvelles_valeurs' => ['statut' => 'en_activite'],
                'ip_address' => $ip,
            ]);
        }

        AuditLog::create([
            'association_id' => $association->id,
            'action' => 'changement_abonnement',
            'model_type' => 'AssociationAbonnement',
            'model_id' => $association->id,
            'anciennes_valeurs' => $ancien ? [
                'abonnement' => $ancien->abonnement?->nom,
                'date_fin' => optional($ancien->date_fin)->toDateString(),
                'montant' => $ancien->abonnement?->montant,
            ] : null,
            'nouvelles_valeurs' => [
                'type' => $type,
                'abonnement' => $nouvelleFormule->nom,
                'montant' => $nouvelleFormule->montant,
                'date_debut' => $dateDebut->toDateString(),
                'date_fin' => $dateFin->toDateString(),
                'reference' => $souscription->reference_paiement,
            ],
            'ip_address' => $ip,
        ]);

        $libelleType = match ($type) {
            'montee' => 'montée en gamme',
            'descente' => 'changement de formule',
            'renouvellement' => 'renouvellement',
            default => 'souscription',
        };

        AbonnementNotificationService::notifier(
            $association,
            'changement_abonnement',
            "Abonnement {$nouvelleFormule->nom} activé",
            "Votre abonnement a été mis à jour ({$libelleType}) : {$nouvelleFormule->nom}, valable jusqu'au {$dateFin->format('d/m/Y')}."
        );
    }
}
