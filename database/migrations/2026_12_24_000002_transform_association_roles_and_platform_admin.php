<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hiérarchie cible :
 *   Super Administrateur -> Administrateur plateforme (platform_admin)
 *   -> Gestionnaire d'association -> Responsable des opérations -> Trésorier -> rôles personnalisés.
 *
 * Transformation associative (sans transfert de permissions) :
 *   ancien « administrateur »  -> « gestionnaire » (conserve ses roles_permissions par role_id)
 *   ancien « gestionnaire »    -> « responsable_operations » (conserve ses seules permissions)
 *
 * Les permissions individuelles (user_permissions) et leurs verrouillages
 * (locked_by_superadmin) ne sont jamais modifiés. Aucune migration déjà exécutée
 * n'est déplacée.
 */
return new class extends Migration
{
    private const PLATFORM_PERMISSIONS = [
        'gerer_associations_plateforme' => 'Gérer les associations de la plateforme',
        'gerer_abonnements_plateforme' => 'Gérer les abonnements et souscriptions de la plateforme',
        'gerer_comptes_plateforme' => 'Gérer les comptes administrateurs plateforme',
        'gerer_roles_plateforme' => 'Gérer les rôles et permissions globales de la plateforme',
        'consulter_audit_plateforme' => 'Consulter le journal d’audit de la plateforme',
        'consulter_statistiques_plateforme' => 'Consulter les statistiques globales de la plateforme',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('roles')) {
            return;
        }

        DB::transaction(function () {
            $this->seedPlatformPermissions();

            // Rôles globaux : libérer « gestionnaire » avant de promouvoir « administrateur ».
            $this->renameRole(null, 'gestionnaire', 'responsable_operations');
            $this->renameRole(null, 'administrateur', 'gestionnaire');

            // Rôles locaux : même transformation, avec fusion sécurisée en cas de collision.
            $associationIds = DB::table('roles')
                ->whereNotNull('association_id')
                ->distinct()
                ->pluck('association_id');

            foreach ($associationIds as $associationId) {
                $this->renameRole((int) $associationId, 'gestionnaire', 'responsable_operations');
                $this->renameRole((int) $associationId, 'administrateur', 'gestionnaire');
            }

            $this->ensureBaseRoles();
            $this->createPlatformAdminRole();
            $this->synchronizeLegacyUserRoleStrings();

            // Les comptes Super Admin gardent une désignation explicite,
            // indépendamment de l'ancien rôle administrateur qui leur était attaché.
            DB::table('users')
                ->where('is_super_admin', true)
                ->update(['role' => 'super_admin']);
        });
    }

    public function down(): void
    {
        // Migration de données additive : le retour arrière n'est pas destructif.
    }

    private function seedPlatformPermissions(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $columns = DB::getSchemaBuilder()->getColumnListing('permissions');

        foreach (self::PLATFORM_PERMISSIONS as $nom => $description) {
            $exists = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->exists();

            if ($exists) {
                continue;
            }

            $row = [
                'association_id' => null,
                'nom' => $nom,
                'description' => $description,
            ];

            if (in_array('groupe', $columns, true)) {
                $row['groupe'] = 'plateforme';
            }
            if (in_array('est_defaut', $columns, true)) {
                $row['est_defaut'] = false;
            }
            if (in_array('created_at', $columns, true)) {
                $row['created_at'] = $now;
            }
            if (in_array('updated_at', $columns, true)) {
                $row['updated_at'] = $now;
            }

            DB::table('permissions')->insert($row);
        }
    }

    /**
     * Base de rôles associative sur une installation fraîche (lorsque les anciens
     * rôles « administrateur » / « gestionnaire » n'existent pas encore).
     */
    private function ensureBaseRoles(): void
    {
        $baseRoles = [
            'responsable_operations' => [
                'description' => 'Responsable des opérations : cycles et membres',
                'permissions' => [
                    'creer_membre', 'modifier_membre', 'creer_cycle', 'demarrer_cycle',
                    'cloturer_cycle', 'cloturer_tour', 'changer_beneficiaire', 'relancer_cycle',
                    'retirer_membre', 'penalite.consulter', 'consulter',
                ],
            ],
            'gestionnaire' => [
                'description' => 'Gestionnaire d’association - Pleins pouvoirs associatifs',
                'permissions' => null, // Toutes les permissions associatives existantes
            ],
            'tresorier' => [
                'description' => 'Gestion des paiements et trésorerie',
                'permissions' => [
                    'enregistrer_paiement', 'corriger_paiement', 'annuler_paiement',
                    'payer_penalite', 'annuler_penalite',
                    'penalite.consulter', 'penalite.appliquer', 'penalite.annuler',
                    'consulter',
                ],
            ],
        ];

        $columns = DB::getSchemaBuilder()->getColumnListing('roles');
        $allGlobalPermissions = Schema::hasTable('permissions')
            ? DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', 'not like', '%_plateforme')
                ->pluck('id')
            : collect();

        foreach ($baseRoles as $nom => $config) {
            $roleId = $this->findRole(null, $nom)?->id;

            if (! $roleId) {
                $row = [
                    'association_id' => null,
                    'nom' => $nom,
                    'description' => $config['description'],
                    'statut' => true,
                    'est_defaut' => true,
                ];
                if (in_array('created_at', $columns, true)) {
                    $row['created_at'] = now();
                }
                if (in_array('updated_at', $columns, true)) {
                    $row['updated_at'] = now();
                }
                $roleId = DB::table('roles')->insertGetId($row);
            }

            if (! Schema::hasTable('roles_permissions')) {
                continue;
            }

            $permissionIds = $config['permissions'] === null
                ? $allGlobalPermissions
                : DB::table('permissions')
                    ->whereNull('association_id')
                    ->whereIn('nom', $config['permissions'])
                    ->pluck('id');

            foreach ($permissionIds as $permissionId) {
                $exists = DB::table('roles_permissions')
                    ->where('role_id', (int) $roleId)
                    ->where('permission_id', (int) $permissionId)
                    ->exists();

                if (! $exists) {
                    DB::table('roles_permissions')->insert([
                        'role_id' => (int) $roleId,
                        'permission_id' => (int) $permissionId,
                    ]);
                }
            }
        }
    }

    private function createPlatformAdminRole(): void
    {
        $existing = DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->whereNull('deleted_at')
            ->first();

        $now = now();
        $roleId = $existing?->id;

        if (! $roleId) {
            $columns = DB::getSchemaBuilder()->getColumnListing('roles');
            $row = [
                'association_id' => null,
                'nom' => 'platform_admin',
                'description' => 'Administrateur de la plateforme : droits globaux définis par le Super Administrateur',
                'statut' => true,
                'est_defaut' => false,
            ];
            if (in_array('created_at', $columns, true)) {
                $row['created_at'] = $now;
            }
            if (in_array('updated_at', $columns, true)) {
                $row['updated_at'] = $now;
            }

            $roleId = DB::table('roles')->insertGetId($row);
        }

        if (! Schema::hasTable('roles_permissions')) {
            return;
        }

        foreach (array_keys(self::PLATFORM_PERMISSIONS) as $nom) {
            $permissionId = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->value('id');

            if (! $permissionId) {
                continue;
            }

            DB::table('roles_permissions')->insertOrIgnore([
                'role_id' => $roleId,
                'permission_id' => (int) $permissionId,
            ]);
        }
    }

    /**
     * Renomme un rôle en conservant son identifiant et donc toutes ses permissions,
     * ou fusionne dans le rôle cible s'il existe déjà pour ce périmètre.
     */
    private function renameRole(?int $associationId, string $from, string $to): void
    {
        $source = $this->findRole($associationId, $from);
        if (! $source) {
            return;
        }

        $target = $this->findRole($associationId, $to);

        if ($target && (int) $target->id !== (int) $source->id) {
            $this->mergeRole((int) $source->id, (int) $target->id, $associationId);

            return;
        }

        DB::table('roles')
            ->where('id', $source->id)
            ->update([
                'nom' => $to,
                'updated_at' => now(),
            ]);

        DB::table('users')
            ->where('role_id', $source->id)
            ->where('role', $from)
            ->update(['role' => $to]);
    }

    private function findRole(?int $associationId, string $nom): ?object
    {
        $query = DB::table('roles')
            ->whereNull('deleted_at')
            ->where('nom', $nom);

        if ($associationId === null) {
            $query->whereNull('association_id');
        } else {
            $query->where('association_id', $associationId);
        }

        return $query->orderBy('id')->first();
    }

    private function mergeRole(int $sourceId, int $targetId, ?int $associationId): void
    {
        DB::table('users')
            ->where('role_id', $sourceId)
            ->update(['role_id' => $targetId]);

        // On ne copie pas les permissions de l'ancien « administrateur » vers
        // « responsable_operations » : seules les personnalisations du rôle
        // fusionné sont conservées.
        if (Schema::hasTable('roles_permissions')) {
            $pairs = DB::table('roles_permissions')->where('role_id', $sourceId)->get();
            foreach ($pairs as $pair) {
                DB::table('roles_permissions')->insertOrIgnore([
                    'role_id' => $targetId,
                    'permission_id' => (int) $pair->permission_id,
                ]);
            }
            DB::table('roles_permissions')->where('role_id', $sourceId)->delete();
        }

        if (Schema::hasTable('association_role_settings') && $associationId !== null) {
            $setting = DB::table('association_role_settings')
                ->where('association_id', $associationId)
                ->where('role_id', $sourceId)
                ->first();

            if ($setting) {
                DB::table('association_role_settings')->insertOrIgnore([
                    'association_id' => $associationId,
                    'role_id' => $targetId,
                    'actif' => $setting->actif,
                    'permissions_customized' => $setting->permissions_customized ?? false,
                ]);
                DB::table('association_role_settings')
                    ->where('association_id', $associationId)
                    ->where('role_id', $sourceId)
                    ->delete();
            }
        }

        if (Schema::hasTable('association_role_permissions') && $associationId !== null) {
            $customs = DB::table('association_role_permissions')
                ->where('association_id', $associationId)
                ->where('role_id', $sourceId)
                ->get();

            foreach ($customs as $custom) {
                DB::table('association_role_permissions')->insertOrIgnore([
                    'association_id' => $associationId,
                    'role_id' => $targetId,
                    'permission_id' => (int) $custom->permission_id,
                ]);
            }
            DB::table('association_role_permissions')
                ->where('association_id', $associationId)
                ->where('role_id', $sourceId)
                ->delete();
        }

        DB::table('roles')
            ->where('id', $sourceId)
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
    }

    private function synchronizeLegacyUserRoleStrings(): void
    {
        $rolesById = DB::table('roles')->pluck('nom', 'id');
        $users = DB::table('users')->select('id', 'role_id', 'role')->get();

        foreach ($users as $user) {
            $newRole = null;

            if ($user->role_id && isset($rolesById[$user->role_id])) {
                $newRole = $rolesById[$user->role_id];
            } elseif ($user->role === 'administrateur') {
                $newRole = 'gestionnaire';
            } elseif ($user->role === 'gestionnaire') {
                $newRole = 'responsable_operations';
            }

            if ($newRole !== null && $newRole !== $user->role) {
                DB::table('users')->where('id', $user->id)->update(['role' => $newRole]);
            }
        }
    }
};
