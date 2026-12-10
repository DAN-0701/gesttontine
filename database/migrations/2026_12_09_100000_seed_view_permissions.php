<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permissions "voir" par écran + permissions d'action du paramétrage.
     *
     * Les permissions existantes de type "consulter" restent en place pour la
     * rétrocompatibilité, mais les écrans sont désormais protégés par une
     * permission "voir_..." explicite.
     */
    private array $permissions = [
        // Consultation (une permission par écran / tableau)
        ['nom' => 'voir_membres',              'description' => 'Voir la liste et la fiche des membres',                     'groupe' => 'membres'],
        ['nom' => 'voir_cycles',               'description' => 'Voir les cycles et leur tableau matriciel',                 'groupe' => 'cycles'],
        ['nom' => 'voir_cotisations',          'description' => 'Voir les cotisations et les paiements d\'un cycle',         'groupe' => 'paiements'],
        ['nom' => 'voir_utilisateurs',         'description' => 'Voir la liste des utilisateurs',                            'groupe' => 'utilisateurs'],
        ['nom' => 'voir_roles',                'description' => 'Voir les rôles et leurs permissions',                       'groupe' => 'administration'],
        ['nom' => 'voir_statuts_membres',      'description' => 'Voir les statuts des membres',                              'groupe' => 'parametrage'],
        ['nom' => 'voir_statuts_utilisateurs', 'description' => 'Voir les statuts des utilisateurs',                         'groupe' => 'administration'],
        ['nom' => 'voir_types_pieces',         'description' => 'Voir les types de pièces d\'identité',                       'groupe' => 'parametrage'],
        ['nom' => 'voir_periodicites',         'description' => 'Voir les périodicités',                                     'groupe' => 'parametrage'],
        ['nom' => 'voir_devises',              'description' => 'Voir les devises de l\'association',                        'groupe' => 'parametrage'],
        ['nom' => 'voir_charte',               'description' => 'Voir la charte et l\'organigramme',                         'groupe' => 'administration'],
        ['nom' => 'voir_abonnement',           'description' => 'Voir l\'abonnement de l\'association',                      'groupe' => 'administration'],
        ['nom' => 'voir_moyens_paiement',      'description' => 'Voir les moyens de paiement disponibles',                   'groupe' => 'moyens_paiement'],
        ['nom' => 'voir_parametres_penalites', 'description' => 'Voir le catalogue des paramètres de pénalités',             'groupe' => 'penalites'],
        ['nom' => 'voir_regles_penalites',     'description' => 'Voir les règles de pénalités de l\'association',             'groupe' => 'penalites'],

        // Actions du paramétrage (rendues administrables dès le Lot 7)
        ['nom' => 'creer_statut_membre',       'description' => 'Créer un statut de membre',                                 'groupe' => 'parametrage'],
        ['nom' => 'modifier_statut_membre',    'description' => 'Activer ou désactiver un statut de membre',                 'groupe' => 'parametrage'],
        ['nom' => 'creer_statut_user',         'description' => 'Créer un statut d\'utilisateur',                            'groupe' => 'administration'],
        ['nom' => 'modifier_statut_user',      'description' => 'Activer ou désactiver un statut d\'utilisateur',            'groupe' => 'administration'],
        ['nom' => 'creer_type_piece',          'description' => 'Créer un type de pièce d\'identité',                        'groupe' => 'parametrage'],
        ['nom' => 'modifier_type_piece',       'description' => 'Modifier un type de pièce d\'identité',                     'groupe' => 'parametrage'],
        ['nom' => 'creer_periodicite',         'description' => 'Créer une périodicité',                                     'groupe' => 'parametrage'],
        ['nom' => 'modifier_periodicite',      'description' => 'Activer ou désactiver une périodicité',                     'groupe' => 'parametrage'],
        ['nom' => 'modifier_devise',           'description' => 'Activer une devise et choisir la devise par défaut',         'groupe' => 'parametrage'],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('roles_permissions')) {
            return;
        }

        $now = now();
        $permissionIds = [];

        foreach ($this->permissions as $permission) {
            $existingId = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $permission['nom'])
                ->value('id');

            if ($existingId !== null) {
                $permissionIds[$permission['nom']] = (int) $existingId;
                continue;
            }

            $permissionIds[$permission['nom']] = (int) DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom'            => $permission['nom'],
                'description'    => $permission['description'],
                'groupe'         => $permission['groupe'],
                'est_defaut'     => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }

        // Règle de rétrocompatibilité : une permission de vue est accordée aux
        // rôles qui possédaient déjà le droit d'action correspondant.
        $viewRules = [
            'voir_membres'              => ['creer_membre', 'modifier_membre', 'supprimer_membre', 'consulter'],
            'voir_cycles'               => ['creer_cycle', 'demarrer_cycle', 'cloturer_cycle', 'cloturer_tour', 'changer_beneficiaire', 'relancer_cycle', 'retirer_membre', 'consulter'],
            'voir_cotisations'          => ['enregistrer_paiement', 'enregistrer_paiement_manuel', 'corriger_paiement', 'annuler_paiement', 'utiliser_caution', 'consulter'],
            'voir_utilisateurs'         => ['creer_utilisateur', 'gerer_roles'],
            'voir_roles'                => ['gerer_roles'],
            'voir_statuts_membres'      => ['gerer_roles'],
            'voir_statuts_utilisateurs' => ['gerer_roles', 'creer_utilisateur'],
            'voir_types_pieces'         => ['gerer_roles'],
            'voir_periodicites'         => ['gerer_roles'],
            'voir_devises'              => ['gerer_roles'],
            'voir_charte'               => ['gerer_charte', 'gerer_roles'],
            'voir_abonnement'           => ['gerer_roles'],
            'voir_moyens_paiement'      => ['consulter_moyens_paiement'],
            'voir_parametres_penalites' => ['parametre_penalite.gerer', 'regle_penalite.gerer'],
            'voir_regles_penalites'     => ['regle_penalite.gerer'],
        ];

        $roles = DB::table('roles')->get();

        foreach ($roles as $role) {
            $roleName = strtolower(trim((string) $role->nom));
            $existingNames = DB::table('roles_permissions')
                ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                ->where('roles_permissions.role_id', $role->id)
                ->pluck('permissions.nom')
                ->map(fn ($name) => strtolower(trim((string) $name)))
                ->all();

            $grants = [];

            if ($roleName === 'administrateur') {
                $grants = array_keys($permissionIds);
            } else {
                foreach ($viewRules as $viewPermission => $requiredPermissions) {
                    if (array_intersect($requiredPermissions, $existingNames)) {
                        $grants[] = $viewPermission;
                    }
                }
            }

            foreach (array_unique($grants) as $permissionName) {
                $permissionId = null;

                // Préférer la copie propre à l'association lorsqu'elle existe,
                // afin que les cases à cocher de l'écran Rôles & Droits
                // correspondent aux permissions réellement enregistrées.
                if ($role->association_id !== null) {
                    $permissionId = DB::table('permissions')
                        ->where('association_id', $role->association_id)
                        ->where('nom', $permissionName)
                        ->value('id');
                }

                if ($permissionId === null) {
                    $permissionId = $permissionIds[$permissionName] ?? null;
                }

                if ($permissionId === null) {
                    continue;
                }

                $exists = DB::table('roles_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (! $exists) {
                    DB::table('roles_permissions')->insert([
                        'role_id'       => $role->id,
                        'permission_id' => $permissionId,
                        'created_at'    => $now,
                        'updated_at'    => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $names = array_column($this->permissions, 'nom');
        $ids = DB::table('permissions')->whereIn('nom', $names)->pluck('id')->all();

        if (! empty($ids) && Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }

        if (! empty($ids) && Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('nom', $names)->delete();
    }
};
