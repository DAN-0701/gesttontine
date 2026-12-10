<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lot 12b : droits de l'écran « Modèles de cautions ».
     */
    private array $permissions = [
        ['nom' => 'voir_cautions',    'description' => 'Voir les modèles de cautions de l\'association', 'groupe' => 'cautions'],
        ['nom' => 'creer_caution',    'description' => 'Créer un modèle de caution',                    'groupe' => 'cautions'],
        ['nom' => 'modifier_caution', 'description' => 'Modifier ou désactiver un modèle de caution',    'groupe' => 'cautions'],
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

        $viewRules = [
            'voir_cautions'    => ['voir_cycles', 'creer_cycle', 'gerer_roles'],
            'creer_caution'    => ['creer_cycle', 'gerer_roles'],
            'modifier_caution' => ['creer_cycle', 'gerer_roles'],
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
                foreach ($viewRules as $permissionName => $requiredPermissions) {
                    if (array_intersect($requiredPermissions, $existingNames)) {
                        $grants[] = $permissionName;
                    }
                }
            }

            foreach (array_unique($grants) as $permissionName) {
                $permissionId = null;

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
