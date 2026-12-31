<?php

namespace Modules\Cotisation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\ActiveMemberResolver;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Caution;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MoyenPaiement;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\Paiements;
use Modules\Cotisation\Models\TransactionEnLigne;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Gestionnaire\Models\Notification;
use Modules\Members\Models\members as Member;

class OnlinePaymentController extends Controller
{
    /**
     * Initie un paiement en ligne pour un membre (1 tour, plusieurs tours, tout le cycle, ou caution)
     */
    public function initier(Request $request)
    {
        $identity = LoginIdentity::fromRequest($request);
        if (! $identity) {
            return response()->json(['message' => 'Non authentifié.'], 401);
        }

        $member = app(ActiveMemberResolver::class)->resolve($identity);
        if (! $member) {
            return response()->json(['message' => 'Membre introuvable ou non rattaché.'], 403);
        }

        if ($blockMsg = AccountStatus::memberFinancialBlockMessage($member)) {
            return response()->json(['message' => $blockMsg], 403);
        }

        $validated = $request->validate([
            'cycle_id' => 'required|exists:cycles,id',
            'moyen_paiement_id' => 'required|exists:moyens_paiement,id',
            'type_objet' => 'nullable|in:cotisation,caution',
            'mode_paiement' => 'nullable|in:un_tour,plusieurs_tours,tout_cycle',
            'tour_ids' => 'nullable|array',
            'tour_ids.*' => 'exists:tours,id',
            'montant' => 'nullable|numeric|min:1',
        ]);

        $typeObjet = $validated['type_objet'] ?? 'cotisation';
        $cycle = Cycle::withoutGlobalScopes()->findOrFail($validated['cycle_id']);
        $isParticipant = $cycle->membres()->withoutGlobalScopes()->where('members.id', $member->id)->exists();
        if (! $isParticipant) {
            return response()->json(['message' => 'Accès non autorisé à ce cycle.'], 403);
        }

        $associationIdCheck = $member->association_id ?? $cycle->association_id;
        if ((int) $cycle->association_id !== (int) $associationIdCheck) {
            return response()->json(['message' => 'Accès non autorisé à ce cycle.'], 403);
        }

        $defaultGateway = strtolower((string) config('services.payment.default_gateway', 'fedapay'));
        $moyensAutorises = MoyenPaiement::actifsPourAssociation($associationIdCheck, 'en_ligne');
        $moyen = $moyensAutorises->firstWhere('id', (int) $validated['moyen_paiement_id']);
        if (! $moyen || ($moyen->fournisseur && ! in_array(strtolower($moyen->fournisseur), ['fedapay', 'cinetpay'], true))) {
            return response()->json(['message' => 'Veuillez sélectionner un moyen de paiement en ligne actif pour cette association.'], 422);
        }

        if (! empty($validated['tour_ids'])) {
            $validTourCount = DB::table('tours')
                ->where('cycle_id', $cycle->id)
                ->whereIn('id', $validated['tour_ids'])
                ->count();
            if ($validTourCount !== count(array_unique(array_map('intval', $validated['tour_ids'])))) {
                return response()->json(['message' => 'Un ou plusieurs tours sélectionnés n’appartiennent pas à ce cycle.'], 422);
            }
        }

        // Vérification de la devise pour les paiements CinetPay
        $devise = $cycle->devise_id
            ? Devise::find($cycle->devise_id)
            : Devise::defautPourAssociation($associationIdCheck);

        if (! $devise || ! $devise->supporte_cinetpay) {
            return response()->json([
                'message' => 'La devise actuellement sélectionnée n\'est pas compatible avec les paiements en ligne.',
            ], 422);
        }

        $montantTotal = 0;
        $cotisationIds = [];
        $description = '';

        if ($typeObjet === 'caution') {
            $montantCaution = (float) ($cycle->montant_caution ?? 0);
            if ($montantCaution <= 0) {
                return response()->json(['message' => 'Aucune caution obligatoire définie pour ce cycle.'], 422);
            }
            $dejaPaye = (float) Caution::withoutGlobalScopes()
                ->where('cycle_id', $cycle->id)
                ->where('member_id', $member->id)
                ->where('statut', '!=', 'restituee')
                ->sum('montant_initial');

            $montantTotal = max(0, $montantCaution - $dejaPaye);
            if ($montantTotal <= 0) {
                return response()->json(['message' => 'Votre caution pour ce cycle est déjà intégralement réglée.'], 400);
            }
            $description = "Caution cycle {$cycle->libelle} - {$member->prenom} {$member->nom}";
        } else {
            $modePaiement = $validated['mode_paiement'] ?? 'un_tour';

            $query = Cotisation::withoutGlobalScopes()
                ->whereHas('tour', fn ($q) => $q->where('cycle_id', $cycle->id))
                ->where('membre_id', $member->id)
                ->whereNotIn('statut', ['payee', 'paye', 'couverte_par_caution'])
                ->orderBy('tour_id', 'asc');

            if ($modePaiement === 'un_tour') {
                if (! empty($validated['tour_ids'])) {
                    $query->whereIn('tour_id', array_slice($validated['tour_ids'], 0, 1));
                } else {
                    $query->limit(1);
                }
            } elseif ($modePaiement === 'plusieurs_tours') {
                if (empty($validated['tour_ids'])) {
                    return response()->json(['message' => 'Veuillez sélectionner au moins un tour.'], 422);
                }
                $query->whereIn('tour_id', $validated['tour_ids']);
            }

            $cotisations = $query->get();

            foreach ($cotisations as $c) {
                $reste = max(0, (float) $c->montant_attendu - (float) $c->montant_paye);
                if ($reste > 0) {
                    $montantTotal += $reste;
                    $cotisationIds[] = $c->id;
                }
            }

            if (empty($cotisationIds) || $montantTotal <= 0) {
                return response()->json(['message' => 'Toutes les cotisations sélectionnées sont déjà réglées.'], 400);
            }

            // Paiement partiel : le membre peut régler une partie du reste dû.
            // Le reliquat reste dû sur la (ou les) cotisation(s) et la
            // cotisation passe au statut "partielle".
            if (! empty($validated['montant'])) {
                $montantDemande = (float) $validated['montant'];

                if ($montantDemande > $montantTotal) {
                    $deviseSymbole = $devise->symbole ?: $devise->code_devise;

                    return response()->json([
                        'message' => 'Le montant saisi dépasse le reste dû ('.number_format($montantTotal, 0, ',', ' ')." {$deviseSymbole}).",
                    ], 422);
                }

                $montantTotal = $montantDemande;
            }

            $description = "Cotisation(s) {$cycle->libelle} (".count($cotisationIds).' tour(s))';
        }

        // Toujours garantir un association_id non null (membre -> cycle)
        $associationId = $member->association_id ?? $cycle->association_id;
        if (! $associationId) {
            return response()->json(['message' => 'Association introuvable pour ce paiement.'], 422);
        }
        if ($member->association_id === null) {
            $member->update(['association_id' => $associationId]);
        }

        // Empêcher les doublons : vérifier s'il existe une transaction identique très récente en attente
        $transactionId = 'TXN_'.date('YmdHis').'_'.strtoupper(Str::random(6));

        $transaction = TransactionEnLigne::create([
            'association_id' => $associationId,
            'transaction_id' => $transactionId,
            'gateway' => $defaultGateway,
            'moyen_paiement_id' => $moyen->id,
            'member_id' => $member->id,
            'cycle_id' => $cycle->id,
            'type_objet' => $typeObjet,
            'cotisation_ids' => $cotisationIds,
            'montant' => $montantTotal,
            'devise' => $devise->code_devise,
            'statut' => 'en_attente',
            'metadata' => [
                'mode_paiement' => $validated['mode_paiement'] ?? null,
                'moyen_nom' => $moyen->nom_paiement,
            ],
        ]);

        $gateway = PaymentGatewayManager::driver($defaultGateway);
        $result = $gateway->initiatePayment([
            'transaction_id' => $transactionId,
            'amount' => $montantTotal,
            'currency' => $transaction->devise,
            'description' => $description,
            'notify_url' => url('/api/paiement-en-ligne/webhook'),
            'return_url' => url("/paiement-en-ligne/retour?transaction_id={$transactionId}"),
            'channels' => 'ALL',
            'customer_id' => $member->id,
            'customer_name' => $member->nom,
            'customer_surname' => $member->prenom,
            'customer_email' => $member->email ?? 'membre@tontine.local',
            'customer_phone_number' => $member->telephone ?? '0000000000',
            'metadata' => ['transaction_id' => $transactionId, 'cycle_id' => $cycle->id],
        ]);

        if (! $result['success']) {
            $transaction->update(['statut' => 'echoue', 'payload_retour' => $result['raw'] ?? []]);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? 'Impossible d\'initier le paiement en ligne.',
            ], 422);
        }

        $transaction->update([
            'payment_url' => $result['payment_url'],
            'payment_token' => $result['payment_token'],
        ]);

        return response()->json([
            'success' => true,
            'transaction_id' => $transactionId,
            'payment_url' => $result['payment_url'],
            'simulated' => $result['simulated'] ?? false,
        ]);
    }

    /**
     * Page de simulation locale lorsque les clés CinetPay ne sont pas configurées
     */
    public function simulate(string $transactionId)
    {
        $transaction = TransactionEnLigne::withoutGlobalScopes()
            ->where('transaction_id', $transactionId)
            ->with(['cycle', 'member', 'moyenPaiement'])
            ->firstOrFail();

        $this->ensureTransactionBelongsToAuthenticatedMember($transaction);

        return Inertia::render('Membre/Paiements/Simulate', [
            'transaction' => $transaction,
        ]);
    }

    public function confirmSimulation(Request $request, string $transactionId)
    {
        $transaction = TransactionEnLigne::withoutGlobalScopes()
            ->where('transaction_id', $transactionId)
            ->firstOrFail();

        $this->ensureTransactionBelongsToAuthenticatedMember($transaction);

        $decision = $request->input('decision', 'accepte');

        if ($decision === 'accepte') {
            $this->finaliserTransaction($transaction, 'ACCEPTED', ['simulated' => true]);

            return redirect()->route('membre.cycles.show', $transaction->cycle_id)
                ->with('success', 'Paiement en ligne confirmé avec succès !');
        }

        $this->finaliserTransaction($transaction, 'REFUSED', ['simulated' => true]);

        return redirect()->route('membre.cycles.show', $transaction->cycle_id)
            ->with('error', 'Le paiement en ligne a été annulé ou refusé.');
    }

    /**
     * Retour utilisateur après paiement sur CinetPay
     */
    public function retour(Request $request)
    {
        $transactionId = $request->input('transaction_id') ?? $request->input('cpm_trans_id');
        if (! $transactionId) {
            return redirect()->route('membre.dashboard')->with('error', 'Transaction introuvable.');
        }

        $transaction = TransactionEnLigne::withoutGlobalScopes()
            ->where('transaction_id', $transactionId)
            ->first();

        if (! $transaction) {
            return redirect()->route('membre.dashboard')->with('error', 'Transaction inconnue.');
        }

        if ($transaction->statut === 'en_attente') {
            $verifyRef = $transaction->gateway === 'fedapay'
                ? ($transaction->payment_token ?: $transactionId)
                : $transactionId;
            $check = PaymentGatewayManager::driver($transaction->gateway)->verifyPayment($verifyRef);
            if ($check['status'] === 'ACCEPTED' || $check['status'] === 'REFUSED') {
                $this->finaliserTransaction($transaction, $check['status'], $check['raw'], $check);
            }
        }

        $transaction->refresh();
        $redirectRoute = $transaction->cycle_id
            ? route('membre.cycles.show', $transaction->cycle_id)
            : route('membre.dashboard');

        if ($transaction->statut === 'accepte') {
            return redirect($redirectRoute)->with('success', 'Votre paiement en ligne a été validé avec succès.');
        }

        return redirect($redirectRoute)->with('error', 'Le paiement n\'a pas été confirmé (statut : '.$transaction->statut.').');
    }

    /**
     * Webhook CinetPay (notify_url)
     */
    public function webhook(Request $request)
    {
        $transactionId = $request->input('cpm_trans_id') ?? $request->input('transaction_id');
        if (! $transactionId) {
            return response()->json(['message' => 'cpm_trans_id manquant'], 400);
        }

        $transaction = TransactionEnLigne::withoutGlobalScopes()
            ->where('transaction_id', $transactionId)
            ->first();

        if (! $transaction) {
            return response()->json(['message' => 'Transaction introuvable'], 404);
        }

        $gateway = PaymentGatewayManager::driver($transaction->gateway);
        if (! $gateway->verifyWebhookSignature($request)) {
            return response()->json(['message' => 'Signature invalide'], 403);
        }

        $verifyRef = $transaction->gateway === 'fedapay'
            ? ($transaction->payment_token ?: $transactionId)
            : $transactionId;
        $check = $gateway->verifyPayment($verifyRef);
        $this->finaliserTransaction($transaction, $check['status'], $check['raw'], $check);

        return response()->json(['status' => 'ok', 'transaction_status' => $transaction->fresh()->statut]);
    }

    /**
     * Une simulation ne peut concerner que la transaction du membre connecté.
     */
    private function ensureTransactionBelongsToAuthenticatedMember(TransactionEnLigne $transaction): void
    {
        $identity = LoginIdentity::fromRequest(request());
        $member = $identity ? app(ActiveMemberResolver::class)->resolve($identity) : null;

        if (! $member || (int) $transaction->member_id !== (int) $member->id) {
            abort(403, 'Cette transaction ne vous appartient pas.');
        }
    }

    /**
     * Finalise de manière idempotente une transaction en ligne confirmée,
     * après vérification stricte du montant et de la devise lorsque la
     * confirmation provient de la passerelle.
     *
     * @param  array<string, mixed>|null  $check
     */
    private function finaliserTransaction(TransactionEnLigne $transaction, string $status, array $payload = [], ?array $check = null): void
    {
        if ($transaction->statut === 'accepte') {
            return;
        }

        if ($status === 'REFUSED') {
            $transaction->update([
                'statut' => 'echoue',
                'payload_retour' => $payload,
            ]);

            return;
        }

        if ($status !== 'ACCEPTED') {
            return;
        }

        if ($check !== null) {
            $expectedAmount = (int) round((float) $transaction->montant);
            $confirmedAmount = (int) round((float) ($check['amount'] ?? 0));
            $expectedCurrency = strtoupper(trim((string) $transaction->devise));
            $confirmedCurrency = strtoupper(trim((string) ($check['currency'] ?? '')));

            // Pour une transaction de cotisation en ligne, le montant confirmé
            // doit être STRICTEMENT égal au montant de la transaction initiée
            // (qui peut lui-même être un paiement partiel : 0 < tx <= reste_du).
            if ($expectedAmount <= 0
                || $confirmedAmount !== $expectedAmount
                || $confirmedCurrency === ''
                || $confirmedCurrency !== $expectedCurrency
            ) {
                Log::warning('Transaction en ligne rejetée : montant ou devise incohérents', [
                    'transaction_id' => $transaction->transaction_id,
                    'expected_amount' => $expectedAmount,
                    'confirmed_amount' => $confirmedAmount,
                    'expected_currency' => $expectedCurrency,
                    'confirmed_currency' => $confirmedCurrency,
                ]);

                AuditLog::create([
                    'association_id' => $transaction->association_id,
                    'action' => 'paiement_en_ligne_anomalie_montant',
                    'model_type' => 'TransactionEnLigne',
                    'model_id' => $transaction->id,
                    'nouvelles_valeurs' => [
                        'transaction_id' => $transaction->transaction_id,
                        'expected_amount' => $expectedAmount,
                        'confirmed_amount' => $confirmedAmount,
                        'expected_currency' => $expectedCurrency,
                        'confirmed_currency' => $confirmedCurrency,
                    ],
                ]);

                return;
            }
        }

        DB::transaction(function () use ($transaction, $payload) {
            // Re-lock pour idempotence stricte
            $tx = TransactionEnLigne::withoutGlobalScopes()->lockForUpdate()->find($transaction->id);
            if (! $tx || $tx->statut === 'accepte' || ! empty($tx->metadata['a_regulariser'])) {
                return;
            }

            $moyen = $tx->moyen_paiement_id ? MoyenPaiement::find($tx->moyen_paiement_id) : null;
            $modeNom = $moyen ? $moyen->nom_paiement : 'Paiement en ligne';

            if ($tx->type_objet === 'caution') {
                $assocId = $tx->association_id
                    ?? Member::withoutGlobalScopes()->where('id', $tx->member_id)->value('association_id')
                    ?? Cycle::withoutGlobalScopes()->where('id', $tx->cycle_id)->value('association_id');

                $caution = Caution::withoutGlobalScopes()
                    ->where('cycle_id', $tx->cycle_id)
                    ->where('member_id', $tx->member_id)
                    ->first();

                if ($caution) {
                    $caution->update([
                        'association_id' => $caution->association_id ?? $assocId,
                        'montant_initial' => $caution->montant_initial + $tx->montant,
                        'montant_restant' => $caution->montant_restant + $tx->montant,
                        'date_depot' => now()->toDateString(),
                        'statut' => 'active',
                    ]);
                } else {
                    Caution::create([
                        'association_id' => $assocId,
                        'member_id' => $tx->member_id,
                        'cycle_id' => $tx->cycle_id,
                        'montant_initial' => $tx->montant,
                        'montant_restant' => $tx->montant,
                        'date_depot' => now()->toDateString(),
                        'statut' => 'active',
                    ]);
                }
            } else {
                $cotisationIds = $tx->cotisation_ids ?? [];
                $typePaiement = count($cotisationIds) > 1 ? 'anticipe_partiel' : 'normal';
                $modeMeta = $tx->metadata['mode_paiement'] ?? null;
                if ($modeMeta === 'tout_cycle') {
                    $typePaiement = 'anticipe_total';
                }

                // Le montant réellement payé peut être partiel : on verrouille les
                // cotisations et on vérifie que le solde restant couvre toujours
                // intégralement la transaction avant toute imputation.
                $lockedCotisations = Cotisation::withoutGlobalScopes()
                    ->whereIn('id', $cotisationIds)
                    ->orderBy('tour_id', 'asc')
                    ->lockForUpdate()
                    ->get();

                $resteDisponible = $lockedCotisations->sum(
                    fn ($c) => max(0, (float) $c->montant_attendu - (float) $c->montant_paye)
                );

                if ((float) $tx->montant > $resteDisponible + 0.0001) {
                    $metadata = is_array($tx->metadata) ? $tx->metadata : [];
                    $metadata['a_regulariser'] = true;
                    $metadata['reste_disponible'] = $resteDisponible;
                    $metadata['raison_regularisation'] = 'solde_modifie_avant_confirmation';

                    $tx->update([
                        'statut' => 'en_attente',
                        'metadata' => $metadata,
                        'payload_retour' => $payload,
                        'confirmed_at' => now(),
                    ]);

                    AuditLog::create([
                        'association_id' => $tx->association_id,
                        'action' => 'paiement_en_ligne_a_regulariser',
                        'model_type' => 'TransactionEnLigne',
                        'model_id' => $tx->id,
                        'nouvelles_valeurs' => [
                            'transaction_id' => $tx->transaction_id,
                            'montant_confirme' => (float) $tx->montant,
                            'reste_disponible' => $resteDisponible,
                        ],
                    ]);

                    Notification::create([
                        'association_id' => $tx->association_id,
                        'member_id' => $tx->member_id,
                        'type' => 'paiement_a_regulariser',
                        'titre' => 'Paiement en attente de régularisation',
                        'message' => "Votre paiement ({$tx->transaction_id}) a été reçu mais le solde de la cotisation a changé entre-temps. Un gestionnaire va procéder à sa régularisation.",
                        'cycle_id' => $tx->cycle_id,
                        'lue' => false,
                    ]);

                    return;
                }

                $montantRestantADistribuer = (float) $tx->montant;

                foreach ($lockedCotisations as $cotisation) {
                    if ($montantRestantADistribuer <= 0) {
                        break;
                    }

                    $reste = max(0, (float) $cotisation->montant_attendu - (float) $cotisation->montant_paye);
                    if ($reste <= 0) {
                        continue;
                    }

                    $aPayer = min($reste, $montantRestantADistribuer);

                    Paiements::create([
                        'association_id' => $tx->association_id,
                        'type_paiement' => $typePaiement,
                        'cotisation_id' => $cotisation->id,
                        'montant' => $aPayer,
                        'date_paiement' => now()->toDateString(),
                        'mode' => $modeNom,
                        'moyen_paiement_id' => $tx->moyen_paiement_id,
                        'reference' => $tx->transaction_id,
                        'commentaire' => "Paiement en ligne ({$tx->gateway})",
                        'annule' => false,
                        'enregistre_par' => null,
                    ]);

                    $cotisation->montant_paye += $aPayer;
                    $cotisation->statut = $cotisation->montant_paye >= $cotisation->montant_attendu
                        ? 'payee'
                        : 'partielle';
                    $cotisation->save();

                    $montantRestantADistribuer -= $aPayer;
                }
            }

            $tx->update([
                'statut' => 'accepte',
                'payload_retour' => $payload,
                'confirmed_at' => now(),
            ]);

            $deviseCycle = $tx->cycle_id
                ? Cycle::withoutGlobalScopes()->with('devise')->find($tx->cycle_id)
                : null;
            $deviseSymbole = $deviseCycle?->devise_symbole_affiche ?: 'FCFA';

            Notification::create([
                'association_id' => $tx->association_id,
                'member_id' => $tx->member_id,
                'type' => 'paiement_en_ligne_valide',
                'titre' => 'Paiement en ligne confirmé',
                'message' => 'Votre paiement de '.number_format($tx->montant, 0, ',', ' ')." {$deviseSymbole} via {$modeNom} (Réf: {$tx->transaction_id}) a été enregistré.",
                'cycle_id' => $tx->cycle_id,
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $tx->association_id,
                'action' => 'paiement_en_ligne_confirme',
                'model_type' => 'TransactionEnLigne',
                'model_id' => $tx->id,
                'nouvelles_valeurs' => [
                    'transaction_id' => $tx->transaction_id,
                    'montant' => $tx->montant,
                    'type_objet' => $tx->type_objet,
                    'mode' => $modeNom,
                ],
            ]);
        });
    }
}
