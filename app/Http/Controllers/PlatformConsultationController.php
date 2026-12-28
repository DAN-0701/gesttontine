<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Caution;
use Modules\Association\Models\ParametrePenalite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\UserPermission;
use Modules\Cotisation\Models\Penalites;
use Modules\Cotisation\Models\UtilisationCaution;

/**
 * Pages consultatives de la supervision plateforme (cautions/penalites,
 * historique des interventions, restrictions de securite). Aucune ecriture :
 * les donnees presentees sont filtrees selon les autorisations serveur.
 */
class PlatformConsultationController extends Controller
{
    private function autoriser(Request $request, string ...$permissions): void
    {
        $user = $request->user('web');
        abort_unless($user, 403, 'Acces reserve a la plateforme.');

        if ($user->isSuperAdmin()) {
            return;
        }

        if ($user->isPlatformAdmin()) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return;
                }
            }
        }

        abort(403, 'Acces non autorise pour ce compte plateforme.');
    }

    public function cautionsPenalites(Request $request): Response
    {
        $this->autoriser($request, 'consulter_cautions_penalites_plateforme', 'gerer_associations_plateforme', 'consulter_statistiques_plateforme');

        $cautions = Caution::withoutGlobalScopes()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'association_id', 'montant_initial', 'montant_restant', 'statut', 'date_depot']);

        $penalites = Penalites::withoutGlobalScopes()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'association_id', 'montant', 'statut', 'date_application', 'motif_annulation']);

        $utilisations = UtilisationCaution::withoutGlobalScopes()
            ->orderByDesc('id')
            ->limit(100)
            ->get(['id', 'association_id', 'montant_utilise', 'date_utilisation']);

        $regles = ParametrePenalite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('categorie')
            ->orderBy('code')
            ->get(['id', 'code', 'categorie', 'nom', 'description', 'unite_valeur', 'actif']);

        return Inertia::render('SuperAdmin/Consultation/Index', [
            'section' => 'cautions-penalites',
            'titre' => 'Cautions et pénalités (consultation)',
            'sousTitre' => 'Vue consultative globale des cautions, pénalités et règles par défaut de la plateforme.',
            'donnees' => [
                'associations' => Association::orderBy('nom')->get(['id', 'nom']),
                'cautions' => $cautions,
                'penalites' => $penalites,
                'utilisations_caution' => $utilisations,
                'regles_globales' => $regles,
                'totaux' => [
                    'cautions_actives' => $cautions->where('statut', 'actif')->count(),
                    'montant_cautions_restant' => (float) $cautions->sum('montant_restant'),
                    'penalites_appliquees' => $penalites->count(),
                    'montant_penalites' => (float) $penalites->sum('montant'),
                ],
            ],
        ]);
    }

    public function historiqueInterventions(Request $request): Response
    {
        $this->autoriser($request, 'consulter_interventions_plateforme', 'consulter_audit_plateforme');

        $interventions = AuditLog::with(['user:id,name,email', 'association:id,nom'])
            ->where(function ($query) {
                $query->where('action', 'like', '%assistance%')
                    ->orWhere('action', 'like', '%intervention%')
                    ->orWhere('action', 'like', '%administration_association%')
                    ->orWhere('model_type', 'AssistanceAutorisation');
            })
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'association_id', 'user_id', 'action', 'model_type', 'model_id', 'ip_address', 'created_at']);

        return Inertia::render('SuperAdmin/Consultation/Index', [
            'section' => 'historique-interventions',
            'titre' => 'Historique des interventions',
            'sousTitre' => 'Interventions d\'assistance et actions realisees en mode Administration Association.',
            'donnees' => [
                'interventions' => $interventions,
            ],
        ]);
    }

    public function restrictionsSecurite(Request $request): Response
    {
        $this->autoriser($request, 'consulter_restrictions_securite_plateforme', 'consulter_audit_plateforme', 'gerer_roles_plateforme', 'gerer_comptes_plateforme');

        $user = $request->user('web');
        $permissionsGlobales = Permission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->orderBy('nom')
            ->get(['id', 'nom', 'description']);

        $verrouillees = UserPermission::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('locked_by_superadmin', true)
            ->count();

        return Inertia::render('SuperAdmin/Consultation/Index', [
            'section' => 'restrictions-securite',
            'titre' => 'Restrictions de sécurité',
            'sousTitre' => 'Regles applicables aux comptes entreprise et a la delegation de permissions.',
            'donnees' => [
                'est_super_admin' => $user->isSuperAdmin(),
                'regles' => [
                    'L\'Administrateur plateforme ne peut ni modifier ses propres permissions, ni celles du Super Admin, ni creer d\'autres Administrateurs plateforme.',
                    'Les permissions globales accordees par le Super Admin s\'appliquent identiquement dans toutes les associations.',
                    'Un Administrateur plateforme n\'obtient jamais automatiquement les droits de Gestionnaire local.',
                    'Les permissions verrouillees par le Super Admin ne peuvent etre retirees depuis l\'interface de delegation.',
                    'La configuration de securite des comptes et des modeles d\'e-mails est reservee au Super Admin.',
                ],
                'permissions_globales' => $permissionsGlobales,
                'permissions_verrouillees' => $verrouillees,
                'actions_administration_association' => AuditLog::where('action', 'action_administration_association')->count(),
            ],
        ]);
    }
}
