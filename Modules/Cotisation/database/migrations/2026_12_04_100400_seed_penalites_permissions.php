<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crée les permissions du moteur de pénalités et les rattache aux rôles par défaut.
     */
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles_permissions')) {
            return;
        }

        $permissions = [
            ['nom' => 'penalite.consulter', 'description' => 'Consulter les pénalités et sanctions', 'groupe' => 'penalites'],
            ['nom' => 'penalite.appliquer', 'description' => 'Appliquer une pénalité ou une sanction et enregistrer son règlement', 'groupe' => 'penalites'],
            ['nom' => 'penalite.annuler', 'description' => 'Annuler une pénalité ou une sanction', 'groupe' => 'penalites'],
            ['nom' => 'parametre_penalite.gerer', 'description' => 'Gérer le catalogue des paramètres de pénalités', 'groupe' => 'penalites'],
            ['nom' => 'regle_penalite.gerer', 'description' => 'Gérer les règles de pénalités de l\'association', 'groupe' => 'penalites'],
        ];

        $now = now();
        $permissionIds = [];

        foreach ($permissions as $permission) {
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
                'nom' => $permission['nom'],
                'description' => $permission['description'],
                'groupe' => $permission['groupe'],
                'est_defaut' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $rolePermissions = [
            'administrateur' => array_keys($permissionIds),
            'tresorier' => ['penalite.consulter', 'penalite.appliquer', 'penalite.annuler'],
            'gestionnaire' => ['penalite.consulter'],
        ];

        $roles = DB::table('roles')->get();

        foreach ($roles as $role) {
            $roleName = strtolower(trim((string) $role->nom));
            $names = $rolePermissions[$roleName] ?? [];

            foreach ($names as $name) {
                $permissionId = $permissionIds[$name] ?? null;
                if ($permissionId === null) {
                    continue;
                }

                $exists = DB::table('roles_permissions')
                    ->where('role_id', $role->id)
                    ->where('permission_id', $permissionId)
                    ->exists();

                if (!$exists) {
                    DB::table('roles_permissions')->insert([
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        $names = [
            'penalite.consulter',
            'penalite.appliquer',
            'penalite.annuler',
            'parametre_penalite.gerer',
            'regle_penalite.gerer',
        ];

        $ids = DB::table('permissions')->whereIn('nom', $names)->pluck('id')->all();

        if (!empty($ids) && Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }

        if (!empty($ids) && Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('nom', $names)->delete();
    }
};
