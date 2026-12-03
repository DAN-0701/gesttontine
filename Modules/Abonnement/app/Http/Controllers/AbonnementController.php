<?php

namespace Modules\Abonnement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Notifications\SubscriptionAccessKeyNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Administration\Models\Notification;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CleAcces;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;

class AbonnementController extends Controller
{
    /**
     * Initier une souscription publique + paiement en ligne (CinetPay)
     */
    public function souscrire(Request $request)
    {
        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
            'nom'           => 'required|string|max:120',
            'prenom'        => 'required|string|max:120',
            'email'         => 'required|email|max:190',
            'telephone'     => 'required|string|max:30',
        ]);

        $abonnement = Abonnement::where('id', $validated['abonnement_id'])
            ->where('statut', 'actif')
            ->firstOrFail();

        $reference = 'SUB_' . date('YmdHis') . '_' . strtoupper(Str::random(6));

        $souscription = SouscriptionAbonnement::create([
            'abonnement_id'      => $abonnement->id,
            'nom'                => $validated['nom'],
            'prenom'             => $validated['prenom'],
            'email'              => trim(strtolower($validated['email'])),
            'telephone'          => $validated['telephone'],
            'montant_paye'       => 0,
            'reference_paiement' => $reference,
            'statut'             => 'en_attente',
            'date_souscription'  => now(),
        ]);

        // Notification automatique lors de la souscription
        Notification::create([
            'type'    => 'souscription_abonnement',
            'titre'   => "Nouvelle souscription : {$abonnement->nom}",
            'message' => "{$validated['prenom']} {$validated['nom']} ({$souscription->email}) a initié une souscription au {$abonnement->nom} ({$abonnement->montant} FCFA).",
            'lue'     => false,
        ]);

        $gateway = PaymentGatewayManager::driver('cinetpay');
        $result = $gateway->initiatePayment([
            'transaction_id'        => $reference,
            'amount'                => (float) $abonnement->montant,
            'currency'              => config('services.cinetpay.currency', 'XOF'),
            'description'           => "Souscription {$abonnement->nom} - GestTontine",
            'notify_url'            => url('/api/abonnements/webhook'),
            'return_url'            => url("/abonnements/retour?reference={$reference}"),
            'channels'              => 'ALL',
            'customer_id'           => $souscription->id,
            'customer_name'         => $validated['nom'],
            'customer_surname'      => $validated['prenom'],
            'customer_email'        => $souscription->email,
            'customer_phone_number' => $validated['telephone'],
            'metadata'              => ['reference' => $reference, 'abonnement_id' => $abonnement->id],
        ]);

        if (!$result['success']) {
            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Impossible d\'initier le paiement CinetPay.',
            ], 422);
        }

        // Si en mode sandbox local (clés CinetPay absentes), rediriger vers le simulateur d'abonnement
        $paymentUrl = !empty($result['simulated'])
            ? url("/abonnements/simulate/{$reference}")
            : $result['payment_url'];

        return response()->json([
            'success'     => true,
            'reference'   => $reference,
            'payment_url' => $paymentUrl,
            'simulated'   => $result['simulated'] ?? false,
        ]);
    }

    /**
     * Simulateur local CinetPay pour les souscriptions d'abonnement
     */
    public function simulate(string $reference)
    {
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with(['abonnement', 'cleAcces'])
            ->firstOrFail();

        return Inertia::render('Landing/AbonnementSimulate', [
            'souscription' => $souscription,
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
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with(['abonnement', 'cleAcces'])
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
        if (!$reference) {
            return redirect()->route('landing')->with('error', 'Référence de souscription introuvable.');
        }

        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with('abonnement')
            ->first();

        if (!$souscription) {
            return redirect()->route('landing')->with('error', 'Souscription introuvable.');
        }

        if ($souscription->statut === 'en_attente') {
            $check = PaymentGatewayManager::driver('cinetpay')->verifyPayment($reference);
            if (in_array($check['status'], ['ACCEPTED', 'REFUSED'])) {
                $this->finaliserSouscription($souscription, $check['status'], $request->ip());
            }
        }

        return redirect()->route('abonnements.resultat', ['reference' => $reference]);
    }

    /**
     * Webhook CinetPay pour les abonnements
     */
    public function webhook(Request $request)
    {
        $reference = $request->input('cpm_trans_id') ?? $request->input('transaction_id') ?? $request->input('reference');
        if (!$reference) {
            return response()->json(['message' => 'Référence manquante'], 400);
        }

        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)
            ->with('abonnement')
            ->first();

        if (!$souscription) {
            return response()->json(['message' => 'Souscription introuvable'], 404);
        }

        $gateway = PaymentGatewayManager::driver('cinetpay');
        if (!$gateway->verifyWebhookSignature($request)) {
            return response()->json(['message' => 'Signature invalide'], 403);
        }

        $check = $gateway->verifyPayment($reference);
        $this->finaliserSouscription($souscription, $check['status'], $request->ip());

        return response()->json(['status' => 'ok', 'souscription_statut' => $souscription->fresh()->statut]);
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
            if (!$sub || $sub->statut === 'paye') {
                return;
            }

            // 1. Rechercher une clé non_utilise non encore réservée par une autre souscription payée
            $assignedKeyIds = SouscriptionAbonnement::whereNotNull('cle_acces_id')
                ->where('statut', 'paye')
                ->pluck('cle_acces_id')
                ->toArray();

            $cle = CleAcces::where('statut', 'non_utilise')
                ->when(!empty($assignedKeyIds), fn($q) => $q->whereNotIn('id', $assignedKeyIds))
                ->first();

            if (!$cle) {
                // Générer automatiquement une nouvelle clé XXXXX-XXXXX-XXXXX
                $codeCle = strtoupper(Str::random(5) . '-' . Str::random(5) . '-' . Str::random(5));
                $cle = CleAcces::create([
                    'cle'    => $codeCle,
                    'statut' => 'non_utilise',
                ]);

                Notification::create([
                    'type'    => 'cle_generee',
                    'titre'   => 'Nouvelle clé d\'activation générée',
                    'message' => "La clé {$cle->cle} a été générée automatiquement pour la souscription {$sub->reference_paiement}.",
                    'lue'     => false,
                ]);

                AuditLog::create([
                    'action'            => 'generation_cle',
                    'model_type'        => 'CleAcces',
                    'model_id'          => $cle->id,
                    'nouvelles_valeurs' => ['cle' => $cle->cle, 'statut' => 'non_utilise'],
                    'ip_address'        => $ip,
                ]);
            }

            // 2. Valider le paiement et attribuer la clé à la souscription
            $montantPaye = $sub->abonnement ? (float) $sub->abonnement->montant : 0;
            $sub->update([
                'montant_paye'      => $montantPaye,
                'cle_acces_id'      => $cle->id,
                'statut'            => 'paye',
                'date_souscription' => now(),
            ]);

            Notification::create([
                'type'    => 'paiement_abonnement',
                'titre'   => "Paiement abonnement validé : " . ($sub->abonnement?->nom ?? 'Pack'),
                'message' => "Paiement de " . number_format($montantPaye, 0, ',', ' ') . " FCFA validé pour {$sub->email}.",
                'lue'     => false,
            ]);

            AuditLog::create([
                'action'            => 'paiement_abonnement',
                'model_type'        => 'SouscriptionAbonnement',
                'model_id'          => $sub->id,
                'nouvelles_valeurs' => [
                    'reference'    => $sub->reference_paiement,
                    'montant_paye' => $montantPaye,
                    'email'        => $sub->email,
                ],
                'ip_address'        => $ip,
            ]);

            AuditLog::create([
                'action'            => 'attribution_cle',
                'model_type'        => 'CleAcces',
                'model_id'          => $cle->id,
                'nouvelles_valeurs' => ['cle' => $cle->cle, 'souscription_id' => $sub->id, 'email' => $sub->email],
                'ip_address'        => $ip,
            ]);

            // 3. Envoyer automatiquement l'email avec la clé d'activation
            try {
                MailNotification::route('mail', $sub->email)->notify(new SubscriptionAccessKeyNotification($cle->cle));
            } catch (\Throwable $e) {
                Log::info("Email clé d'activation pour {$sub->email} : {$cle->cle}");
            }

            Notification::create([
                'type'    => 'cle_envoyee',
                'titre'   => 'Clé d\'activation envoyée par email',
                'message' => "La clé {$cle->cle} a été envoyée à {$sub->email}.",
                'lue'     => false,
            ]);
        });
    }
}
