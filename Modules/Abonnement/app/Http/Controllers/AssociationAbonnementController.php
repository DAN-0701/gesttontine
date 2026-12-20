<?php

namespace Modules\Abonnement\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use App\Support\PerPage;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\Association;
use Modules\Cotisation\Services\Gateways\PaymentGatewayManager;

/**
 * Espace « Mon abonnement » de l'administrateur d'association.
 */
class AssociationAbonnementController extends Controller
{
    public function __construct(
        private readonly AssociationSubscriptionAccessService $subscriptionAccess
    ) {}

    /**
     * Affiche l'abonnement en cours, les formules disponibles et l'historique.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        abort_if(! $user || ! $user->effectiveAssociationId(), 403);
        $this->autoriserPermissionAbonnement($user, 'voir_abonnement');

        $association = Association::findOrFail($user->effectiveAssociationId());

        $historique = AssociationAbonnement::with(['abonnement', 'ancienAbonnement'])
            ->where('association_id', $association->id)
            ->orderByDesc('date_debut')
            ->orderByDesc('id')
            ->paginate(PerPage::resolve($request))
            ->withQueryString();

        $courant = AssociationAbonnement::with('abonnement')
            ->where('association_id', $association->id)
            ->where('statut', 'actif')
            ->orderByDesc('date_fin')
            ->first();

        $joursRestants = $courant
            ? (int) round(Carbon::today()->diffInDays($courant->date_fin, false))
            : null;

        return Inertia::render('Abonnement/Index', [
            'association' => $association->only(['id', 'nom', 'statut']),
            'courant' => $courant,
            'joursRestants' => $joursRestants,
            'historique' => $historique,
            'abonnements' => Abonnement::where('statut', 'actif')->orderBy('montant')->get(),
            'canRenew' => $this->subscriptionAccess->canRenew($user),
        ]);
    }

    /**
     * Initie une souscription (ou un changement de formule) pour l'association connectée.
     */
    public function souscrire(Request $request)
    {
        $validated = $request->validate([
            'abonnement_id' => 'required|exists:abonnements,id',
        ]);

        $user = Auth::user();
        abort_if(! $user || ! $user->effectiveAssociationId(), 403);
        $this->autoriserPermissionAbonnement($user, 'renouveler_abonnement');

        $association = Association::findOrFail($user->effectiveAssociationId());

        $abonnement = Abonnement::where('id', $validated['abonnement_id'])
            ->where('statut', 'actif')
            ->firstOrFail();

        $reference = 'ASA_'.date('YmdHis').'_'.strtoupper(Str::random(6));

        $souscription = SouscriptionAbonnement::create([
            'abonnement_id' => $abonnement->id,
            'association_id' => $association->id,
            'nom' => $user->name,
            'prenom' => '',
            'email' => $user->email,
            'telephone' => $association->telephone,
            'montant_paye' => 0,
            'reference_paiement' => $reference,
            'statut' => 'en_attente',
            'date_souscription' => now(),
        ]);

        $gateway = PaymentGatewayManager::driver('cinetpay');
        $result = $gateway->initiatePayment([
            'transaction_id' => $reference,
            'amount' => (float) $abonnement->montant,
            'currency' => config('services.cinetpay.currency', 'XOF'),
            'description' => "Abonnement {$abonnement->nom} - {$association->nom}",
            'notify_url' => url('/api/abonnements/webhook'),
            'return_url' => url("/abonnements/retour?reference={$reference}"),
            'channels' => 'ALL',
            'customer_id' => $souscription->id,
            'customer_name' => $user->name,
            'customer_email' => $user->email,
            'customer_phone_number' => $association->telephone,
            'metadata' => [
                'reference' => $reference,
                'abonnement_id' => $abonnement->id,
                'association_id' => $association->id,
            ],
        ]);

        if (! $result['success']) {
            Log::warning('Échec initiation paiement abonnement association', [
                'association_id' => $association->id,
                'reference' => $reference,
                'message' => $result['message'] ?? null,
            ]);

            return response()->json([
                'success' => false,
                'message' => $result['message'] ?? "Impossible d'initier le paiement de l'abonnement.",
            ], 422);
        }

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
     * Seuls l'administrateur de l'association et les gestionnaires autorisés
     * peuvent consulter ou modifier l'abonnement.
     */
    private function autoriserPermissionAbonnement($user, string $permission): void
    {
        abort_unless(
            $user instanceof Users
                && ($permission === 'voir_abonnement'
                    ? $this->subscriptionAccess->canView($user)
                    : $this->subscriptionAccess->canRenew($user)),
            403
        );
    }
}
