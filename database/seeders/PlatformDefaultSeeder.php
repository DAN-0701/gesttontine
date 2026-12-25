<?php

namespace Database\Seeders;

use App\Models\Users;
use App\Services\TemporaryPasswordService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Association\Models\CleAcces;
use Modules\Association\Models\Devise;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;

class PlatformDefaultSeeder extends Seeder
{
    public function run(): void
    {
        // Assouplir la colonne role de users si elle était un enum restreint
        try {
            DB::statement('ALTER TABLE users MODIFY COLUMN role VARCHAR(50) NULL');
        } catch (\Exception $e) {
        }

        // 1. Clés d'accès entreprise pour créer des associations
        $cles = [
            'KEY-DEMO-2026-001',
            'KEY-DEMO-2026-002',
            'KEY-DEMO-2026-003',
            'KEY-DEMO-2026-004',
            'KEY-DEMO-2026-005',
        ];
        foreach ($cles as $cle) {
            CleAcces::firstOrCreate(
                ['cle_hash' => CleAcces::hashKey($cle)],
                ['cle' => $cle, 'statut' => 'non_utilise']
            );
        }

        // 2. Rôles par défaut (hiérarchie cible)
        $defaultRoles = [
            ['nom' => 'gestionnaire', 'description' => 'Gestionnaire d’association - Pleins pouvoirs associatifs', 'statut' => true, 'est_defaut' => true],
            ['nom' => 'responsable_operations', 'description' => 'Responsable des opérations : cycles et membres', 'statut' => true, 'est_defaut' => true],
            ['nom' => 'tresorier', 'description' => 'Gestion des paiements et trésorerie', 'statut' => true, 'est_defaut' => true],
            ['nom' => 'platform_admin', 'description' => 'Administrateur plateforme : droits globaux définis par le Super Administrateur', 'statut' => true, 'est_defaut' => false],
        ];
        $roleModels = [];
        foreach ($defaultRoles as $r) {
            $roleModels[$r['nom']] = Role::firstOrCreate(
                ['nom' => $r['nom'], 'association_id' => null],
                $r
            );
        }

        // 3. Permissions globales par défaut
        $permissionsList = [
            ['nom' => 'creer_membre', 'description' => 'Créer un membre', 'groupe' => 'membres'],
            ['nom' => 'modifier_membre', 'description' => 'Modifier un membre', 'groupe' => 'membres'],
            ['nom' => 'supprimer_membre', 'description' => 'Supprimer ou radier un membre', 'groupe' => 'membres'],
            ['nom' => 'creer_cycle', 'description' => 'Créer un cycle de tontine', 'groupe' => 'cycles'],
            ['nom' => 'demarrer_cycle', 'description' => 'Démarrer un cycle', 'groupe' => 'cycles'],
            ['nom' => 'cloturer_cycle', 'description' => 'Clôturer un cycle', 'groupe' => 'cycles'],
            ['nom' => 'cloturer_tour', 'description' => 'Clôturer un tour de cotisation', 'groupe' => 'cycles'],
            ['nom' => 'changer_beneficiaire', 'description' => 'Changer l\'ordre ou le bénéficiaire d\'un tour', 'groupe' => 'cycles'],
            ['nom' => 'relancer_cycle', 'description' => 'Relancer un cycle terminé', 'groupe' => 'cycles'],
            ['nom' => 'retirer_membre', 'description' => 'Retirer un membre d\'un cycle actif', 'groupe' => 'cycles'],
            ['nom' => 'enregistrer_paiement', 'description' => 'Enregistrer un paiement de cotisation', 'groupe' => 'paiements'],
            ['nom' => 'corriger_paiement', 'description' => 'Corriger un paiement', 'groupe' => 'paiements'],
            ['nom' => 'annuler_paiement', 'description' => 'Annuler un paiement', 'groupe' => 'paiements'],
            ['nom' => 'payer_penalite', 'description' => 'Régler une pénalité', 'groupe' => 'penalites'],
            ['nom' => 'annuler_penalite', 'description' => 'Annuler une pénalité', 'groupe' => 'penalites'],
            ['nom' => 'penalite.consulter', 'description' => 'Consulter les pénalités et sanctions', 'groupe' => 'penalites'],
            ['nom' => 'penalite.appliquer', 'description' => 'Appliquer une pénalité ou une sanction et enregistrer son règlement', 'groupe' => 'penalites'],
            ['nom' => 'penalite.annuler', 'description' => 'Annuler une pénalité ou une sanction', 'groupe' => 'penalites'],
            ['nom' => 'parametre_penalite.gerer', 'description' => 'Gérer le catalogue des paramètres de pénalités', 'groupe' => 'penalites'],
            ['nom' => 'regle_penalite.gerer', 'description' => 'Gérer les règles de pénalités de l\'association', 'groupe' => 'penalites'],
            ['nom' => 'creer_utilisateur', 'description' => 'Créer un utilisateur pour l\'association', 'groupe' => 'utilisateurs'],
            ['nom' => 'gerer_roles', 'description' => 'Gérer les rôles et permissions', 'groupe' => 'administration'],
            ['nom' => 'personnaliser_role', 'description' => 'Personnaliser les permissions des rôles de l’association', 'groupe' => 'administration'],
            ['nom' => 'gerer_charte', 'description' => 'Gérer la charte et organigramme', 'groupe' => 'administration'],
            ['nom' => 'voir_abonnement', 'description' => 'Voir l’abonnement de l’association', 'groupe' => 'abonnements'],
            ['nom' => 'renouveler_abonnement', 'description' => 'Renouveler ou changer la formule de l’abonnement', 'groupe' => 'abonnements'],
            ['nom' => 'consulter', 'description' => 'Consulter les données générales', 'groupe' => 'general'],
            ['nom' => 'gerer_associations_plateforme', 'description' => 'Gérer les associations de la plateforme', 'groupe' => 'plateforme'],
            ['nom' => 'gerer_abonnements_plateforme', 'description' => 'Gérer les abonnements et souscriptions de la plateforme', 'groupe' => 'plateforme'],
            ['nom' => 'gerer_comptes_plateforme', 'description' => 'Gérer les comptes administrateurs plateforme', 'groupe' => 'plateforme'],
            ['nom' => 'gerer_roles_plateforme', 'description' => 'Gérer les rôles et permissions globales de la plateforme', 'groupe' => 'plateforme'],
            ['nom' => 'consulter_audit_plateforme', 'description' => 'Consulter le journal d’audit de la plateforme', 'groupe' => 'plateforme'],
            ['nom' => 'consulter_statistiques_plateforme', 'description' => 'Consulter les statistiques globales de la plateforme', 'groupe' => 'plateforme'],
        ];

        foreach ($permissionsList as $p) {
            $perm = Permission::firstOrCreate(
                ['nom' => $p['nom'], 'association_id' => null],
                array_merge($p, ['est_defaut' => true])
            );
            if (in_array($p['nom'], ['voir_abonnement', 'renouveler_abonnement'], true)) {
                $perm->forceFill([
                    'description' => $p['description'],
                    'groupe' => $p['groupe'],
                    'est_defaut' => true,
                ])->save();
            }

            // Associer aux rôles par défaut
            if (isset($roleModels['gestionnaire'])) {
                RolePermission::firstOrCreate(['role_id' => $roleModels['gestionnaire']->id, 'permission_id' => $perm->id]);
            }

            if (isset($roleModels['responsable_operations']) && in_array($p['nom'], [
                'creer_membre', 'modifier_membre', 'creer_cycle', 'demarrer_cycle',
                'cloturer_cycle', 'cloturer_tour', 'changer_beneficiaire', 'relancer_cycle',
                'retirer_membre', 'penalite.consulter', 'consulter',
            ])) {
                RolePermission::firstOrCreate(['role_id' => $roleModels['responsable_operations']->id, 'permission_id' => $perm->id]);
            }

            if (isset($roleModels['platform_admin']) && str_ends_with($p['nom'], '_plateforme')) {
                RolePermission::firstOrCreate(['role_id' => $roleModels['platform_admin']->id, 'permission_id' => $perm->id]);
            }

            if (isset($roleModels['tresorier']) && in_array($p['nom'], [
                'enregistrer_paiement', 'corriger_paiement', 'annuler_paiement',
                'payer_penalite', 'annuler_penalite',
                'penalite.consulter', 'penalite.appliquer', 'penalite.annuler',
                'consulter',
            ])) {
                RolePermission::firstOrCreate(['role_id' => $roleModels['tresorier']->id, 'permission_id' => $perm->id]);
            }
        }

        // 4. Statuts Membres
        $statutsMembres = [
            ['code_statut' => 'actif', 'description_statut' => 'Membre actif'],
            ['code_statut' => 'desactive', 'description_statut' => 'Membre temporairement désactivé'],
            ['code_statut' => 'suspendu', 'description_statut' => 'Membre suspendu'],
            ['code_statut' => 'radie', 'description_statut' => 'Membre radié'],
        ];
        foreach ($statutsMembres as $sm) {
            StatutMembre::firstOrCreate(
                ['code_statut' => $sm['code_statut'], 'association_id' => null],
                array_merge($sm, ['est_defaut' => true])
            );
        }

        // 5. Statuts Utilisateurs
        $statutsUsers = [
            ['code_statut' => 'actif', 'description_statut' => 'Utilisateur actif'],
            ['code_statut' => 'en_attente', 'description_statut' => 'En attente de première connexion'],
            ['code_statut' => 'desactive', 'description_statut' => 'Utilisateur désactivé'],
            ['code_statut' => 'bloque', 'description_statut' => 'Utilisateur bloqué'],
        ];
        foreach ($statutsUsers as $su) {
            StatutUser::firstOrCreate(
                ['code_statut' => $su['code_statut'], 'association_id' => null],
                array_merge($su, ['est_defaut' => true])
            );
        }

        // 6. Périodicités
        $periodicites = [
            ['code_periodicite' => 'journalier', 'description' => 'Tous les jours', 'duree_jours' => 1, 'duree_mois' => 0],
            ['code_periodicite' => 'hebdomadaire', 'description' => 'Toutes les semaines', 'duree_jours' => 7, 'duree_mois' => 0],
            ['code_periodicite' => 'mensuelle', 'description' => 'Tous les mois', 'duree_jours' => 30, 'duree_mois' => 1],
            ['code_periodicite' => 'trimestrielle', 'description' => 'Tous les 3 mois', 'duree_jours' => 90, 'duree_mois' => 3],
            ['code_periodicite' => 'semestrielle', 'description' => 'Tous les 6 mois', 'duree_jours' => 180, 'duree_mois' => 6],
            ['code_periodicite' => 'annuelle', 'description' => 'Tous les ans', 'duree_jours' => 365, 'duree_mois' => 12],
        ];
        foreach ($periodicites as $per) {
            Periodicite::firstOrCreate(
                ['code_periodicite' => $per['code_periodicite'], 'association_id' => null],
                array_merge($per, ['est_defaut' => true])
            );
        }

        // 7. Devises
        $devises = [
            ['code_devise' => 'FCFA', 'nom_devise' => 'Franc CFA (XOF/XAF)'],
            ['code_devise' => 'EUR', 'nom_devise' => 'Euro (€)'],
            ['code_devise' => 'USD', 'nom_devise' => 'Dollar US ($)'],
        ];
        foreach ($devises as $dev) {
            Devise::firstOrCreate(
                ['code_devise' => $dev['code_devise'], 'association_id' => null],
                array_merge($dev, ['est_defaut' => true])
            );
        }

        // 8. Super Administrateur de la plateforme (identité explicite)
        $superAdmin = Users::withoutGlobalScopes()
            ->where('is_super_admin', true)
            ->where('email', 'superadmin@gesttontine.com')
            ->first();
        if (! $superAdmin) {
            $superAdmin = Users::create([
                'association_id' => null,
                'is_super_admin' => true,
                'role_id' => null,
                'name' => 'Super Administrateur Plateforme',
                'email' => 'superadmin@gesttontine.com',
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => 'super_admin',
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);

            app(TemporaryPasswordService::class)->issue($superAdmin);
        }
    }
}
