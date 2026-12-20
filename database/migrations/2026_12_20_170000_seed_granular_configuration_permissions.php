<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        ['nom' => 'activer_type_piece', 'description' => 'Activer un type de pièce d’identité personnalisé', 'groupe' => 'parametrage'],
        ['nom' => 'desactiver_type_piece', 'description' => 'Désactiver un type de pièce d’identité personnalisé', 'groupe' => 'parametrage'],
        ['nom' => 'supprimer_type_piece', 'description' => 'Supprimer un type de pièce d’identité personnalisé', 'groupe' => 'parametrage'],
        ['nom' => 'creer_parametre_penalite', 'description' => 'Créer un paramètre de pénalité pour l’association', 'groupe' => 'penalites'],
        ['nom' => 'modifier_parametre_penalite', 'description' => 'Modifier un paramètre de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'activer_parametre_penalite', 'description' => 'Activer un paramètre de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'desactiver_parametre_penalite', 'description' => 'Désactiver un paramètre de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'supprimer_parametre_penalite', 'description' => 'Supprimer un paramètre de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'creer_regle_penalite', 'description' => 'Créer une règle de pénalité pour l’association', 'groupe' => 'penalites'],
        ['nom' => 'modifier_regle_penalite', 'description' => 'Modifier une règle de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'activer_regle_penalite', 'description' => 'Activer une règle de pénalité de l’association', 'groupe' => 'penalites'],
        ['nom' => 'desactiver_regle_penalite', 'description' => 'Désactiver une règle de pénalité de l’association', 'groupe' => 'penalites'],
    ];

    private array $legacyGrants = [
        'modifier_type_piece' => ['activer_type_piece', 'desactiver_type_piece'],
        'parametre_penalite.gerer' => [
            'creer_parametre_penalite',
            'modifier_parametre_penalite',
            'activer_parametre_penalite',
            'desactiver_parametre_penalite',
            'supprimer_parametre_penalite',
        ],
        'regle_penalite.gerer' => [
            'creer_regle_penalite',
            'modifier_regle_penalite',
            'activer_regle_penalite',
            'desactiver_regle_penalite',
        ],
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $permissionIds = [];

        foreach ($this->permissions as $permission) {
            $permissionId = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $permission['nom'])
                ->value('id');

            if ($permissionId === null) {
                $permissionId = DB::table('permissions')->insertGetId([
                    'association_id' => null,
                    'nom' => $permission['nom'],
                    'description' => $permission['description'],
                    'groupe' => $permission['groupe'],
                    'est_defaut' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('permissions')->where('id', $permissionId)->update([
                    'description' => $permission['description'],
                    'groupe' => $permission['groupe'],
                    'updated_at' => $now,
                ]);
            }

            $permissionIds[$permission['nom']] = (int) $permissionId;
        }

        if (Schema::hasTable('roles_permissions') && Schema::hasTable('roles')) {
            foreach (DB::table('roles')->get() as $role) {
                $existingNames = DB::table('roles_permissions')
                    ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                    ->where('roles_permissions.role_id', $role->id)
                    ->pluck('permissions.nom')
                    ->all();

                $grants = strtolower(trim((string) $role->nom)) === 'administrateur'
                    ? array_keys($permissionIds)
                    : [];

                foreach ($this->legacyGrants as $legacyPermission => $granularPermissions) {
                    if (in_array($legacyPermission, $existingNames, true)) {
                        $grants = array_merge($grants, $granularPermissions);
                    }
                }

                foreach (array_unique($grants) as $permissionName) {
                    DB::table('roles_permissions')->insertOrIgnore([
                        'role_id' => $role->id,
                        'permission_id' => $permissionIds[$permissionName],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }

        if (Schema::hasTable('user_permissions')) {
            foreach ($this->legacyGrants as $legacyPermission => $granularPermissions) {
                $overrides = DB::table('user_permissions')
                    ->join('permissions', 'permissions.id', '=', 'user_permissions.permission_id')
                    ->where('permissions.nom', $legacyPermission)
                    ->where(function ($query) {
                        $query->whereNull('permissions.association_id')
                            ->orWhereColumn('permissions.association_id', 'user_permissions.association_id');
                    })
                    ->select('user_permissions.*')
                    ->get();

                foreach ($overrides as $override) {
                    foreach ($granularPermissions as $permissionName) {
                        $permissionId = $permissionIds[$permissionName];
                        $exists = DB::table('user_permissions')
                            ->where('user_id', $override->user_id)
                            ->where('permission_id', $permissionId)
                            ->exists();

                        if ($exists) {
                            continue;
                        }

                        $row = [
                            'association_id' => $override->association_id,
                            'user_id' => $override->user_id,
                            'permission_id' => $permissionId,
                            'autorise' => $override->autorise,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                        if (Schema::hasColumn('user_permissions', 'locked_by_superadmin')) {
                            $row['locked_by_superadmin'] = $override->locked_by_superadmin;
                        }

                        DB::table('user_permissions')->insert($row);
                    }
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
        $ids = DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', $names)
            ->pluck('id');

        if ($ids->isNotEmpty() && Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if ($ids->isNotEmpty() && Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
