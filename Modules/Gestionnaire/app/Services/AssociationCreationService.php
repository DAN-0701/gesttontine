<?php

namespace Modules\Gestionnaire\Services;

use App\Models\Users;
use App\Services\TemporaryPasswordService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Abonnement\Http\Controllers\AbonnementController;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Gestionnaire\Models\Notification;
use Modules\Association\Http\Controllers\AssociationRegistrationController;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Charte;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\Role;

/**
 * Création d'une association "en entreprise" par le superadministrateur :
 * souscription (dont main en main), clé d'accès, données par défaut,
 * administrateur avec mot de passe temporaire et charte facultative.
 */
class AssociationCreationService
{
    public function __construct(
        private readonly TemporaryPasswordService $temporaryPasswords
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @return array{association: Association, souscription: SouscriptionAbonnement, admin: Users, cle: CleAcces, moyen: MoyenPaiement}
     */
    public function create(array $data): array
    {
        $abonnement = Abonnement::whereKey($data['abonnement_id'])
            ->where('statut', 'actif')
            ->firstOrFail();

        $moyen = MoyenPaiement::pourAbonnement(true)->firstWhere('id', (int) $data['moyen_paiement_id']);

        abort_if(! $moyen, 422, "Ce moyen de paiement n'est pas disponible pour un abonnement.");

        return DB::transaction(function () use ($data, $abonnement, $moyen) {
            $association = Association::create([
                'nom' => $data['association_nom'],
                'adresse' => $data['association_adresse'] ?? null,
                'telephone' => $data['souscripteur_telephone'] ?? null,
                'email' => strtolower(trim($data['souscripteur_email'])),
                'moyen_paiement' => $data['association_moyen_paiement'] ?? null,
                'statut' => 'en_activite',
            ]);

            // Une clé déjà réservée par une souscription (même en attente) ne doit pas être réattribuée.
            $cleIdsReservees = SouscriptionAbonnement::whereNotNull('cle_acces_id')
                ->pluck('cle_acces_id')
                ->all();

            $cle = CleAcces::where('statut', 'non_utilise')
                ->when($cleIdsReservees !== [], fn ($query) => $query->whereNotIn('id', $cleIdsReservees))
                ->first();

            if (! $cle) {
                $cle = CleAcces::create([
                    'cle' => strtoupper(Str::random(5).'-'.Str::random(5).'-'.Str::random(5)),
                    'statut' => 'non_utilise',
                ]);
            }

            $reference = 'ENT_'.date('YmdHis').'_'.strtoupper(Str::random(6));

            $souscription = SouscriptionAbonnement::create([
                'abonnement_id' => $abonnement->id,
                'association_id' => $association->id,
                'moyen_paiement_id' => $moyen->id,
                'nom' => $data['souscripteur_nom'],
                'prenom' => $data['souscripteur_prenom'] ?? '',
                'email' => strtolower(trim($data['souscripteur_email'])),
                'telephone' => $data['souscripteur_telephone'] ?? '',
                'montant_paye' => 0,
                'reference_paiement' => $reference,
                'cle_acces_id' => $cle->id,
                'statut' => 'en_attente',
                'date_souscription' => now(),
            ]);

            $cle->update([
                'association_id' => $association->id,
                'statut' => 'utilise',
            ]);

            $registrationController = app(AssociationRegistrationController::class);
            $registrationController->seedDefaultAssociationData($association->id);
            $registrationController->syncInitialPaymentMethods(
                $association->id,
                $data['association_moyen_paiement'] ?? null
            );

            $adminRole = Role::withoutGlobalScopes()
                ->whereNull('association_id')
                ->whereIn('nom', ['gestionnaire', 'administrateur'])
                ->whereNull('deleted_at')
                ->orderByRaw("CASE WHEN nom = 'gestionnaire' THEN 0 ELSE 1 END")
                ->first();

            abort_if(! $adminRole, 422, "Le rôle gestionnaire de la plateforme est introuvable.");

            $admin = Users::create([
                'association_id' => $association->id,
                'role_id' => $adminRole->id,
                'name' => $data['admin_nom'],
                'email' => strtolower(trim($data['admin_email'])),
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => $adminRole->nom,
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);
            $this->temporaryPasswords->issue($admin);

            $docCharte = $data['doc_charte'] ?? null;
            $docOrganigramme = $data['doc_organigramme'] ?? null;
            $chartePath = $docCharte instanceof UploadedFile
                ? $docCharte->store('chartes/'.$association->id, 'public')
                : null;
            $organigrammePath = $docOrganigramme instanceof UploadedFile
                ? $docOrganigramme->store('organigrammes/'.$association->id, 'public')
                : null;

            if ($chartePath || $organigrammePath || ! empty($data['contenu']) || ! empty($data['contenu_organigramme'])) {
                Charte::create([
                    'association_id' => $association->id,
                    'contenu' => $data['contenu'] ?? null,
                    'doc_charte' => $chartePath,
                    'doc_organigramme' => $organigrammePath,
                    'contenu_organigramme' => $data['contenu_organigramme'] ?? null,
                ]);
            }

            Notification::create([
                'association_id' => $association->id,
                'type' => 'creation_association',
                'titre' => "Association créée : {$association->nom}",
                'message' => "Création par le superadministrateur avec le moyen de paiement {$moyen->nom_paiement}.",
                'lue' => false,
            ]);

            AuditLog::create([
                'association_id' => $association->id,
                'user_id' => $data['user_id'] ?? null,
                'action' => 'creation_association_entreprise',
                'model_type' => 'Association',
                'model_id' => $association->id,
                'nouvelles_valeurs' => [
                    'nom' => $association->nom,
                    'abonnement_id' => $abonnement->id,
                    'moyen_paiement' => $moyen->code_paiement,
                    'reference' => $reference,
                ],
                'ip_address' => $data['ip'] ?? null,
            ]);

            // Les moyens manuels sont encaissés directement par le superadministrateur.
            if ($moyen->type_paiement === 'manuel') {
                app(AbonnementController::class)->finaliserPaiementManuel($souscription, $data['ip'] ?? null);
            }

            return [
                'association' => $association,
                'souscription' => $souscription->fresh(),
                'admin' => $admin,
                'cle' => $cle,
                'moyen' => $moyen,
            ];
        });
    }
}
