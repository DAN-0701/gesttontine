<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permission de modification des utilisateurs.
     *
     * Jusqu'ici, la fiche utilisateur ne disposait que de "creer_utilisateur"
     * et "gerer_roles". Le changement rapide de statut (et plus généralement
     * la modification d'un compte) nécessite une permission d'action dédiée,
     * administrable dans Rôles & Droits comme les autres.
     *
     * Rétrocompatibilité : la permission est accordée aux rôles qui savaient
     * déjà gérer les utilisateurs ou les rôles.
     */
    public function up(): void
    {
        if (! Schema::hasTable('permissions')
            || ! Schema::hasTable('roles')
            || ! Schema::hasTable('roles_permissions')) {
            return;
        }

        $now = now();

        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'modifier_utilisateur')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom'            => 'modifier_utilisateur',
                'description'    => 'Modifier un utilisateur (statut, informations du compte)',
                'groupe'         => 'utilisateurs',
                'est_defaut'     => true,
                'created_at'     => $now,
                'updated_at'     => $now,
            ]);
        }

        $permissionId = (int) $permissionId;

        $rolesQuery = DB::table('roles');
        if (Schema::hasColumn('roles', 'deleted_at')) {
            $rolesQuery->whereNull('deleted_at');
        }

        foreach ($rolesQuery->get() as $role) {
            $existingNames = DB::table('roles_permissions')
                ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                ->where('roles_permissions.role_id', $role->id)
                ->pluck('permissions.nom')
                ->map(fn ($name) => strtolower(trim((string) $name)))
                ->all();

            $roleName = strtolower(trim((string) $role->nom));

            $shouldGrant = $roleName === 'administrateur'
                || in_array('gerer_roles', $existingNames, true)
                || in_array('creer_utilisateur', $existingNames, true);

            if (! $shouldGrant) {
                continue;
            }

            // Préférer la copie de la permission propre à l'association quand
            // elle existe, pour que la case cochée dans Rôles & Droits
            // corresponde à l'enregistrement réellement utilisé.
            $rolePermissionId = $permissionId;
            if ($role->association_id !== null) {
                $rolePermissionId = (int) (DB::table('permissions')
                    ->where('association_id', $role->association_id)
                    ->where('nom', 'modifier_utilisateur')
                    ->value('id') ?? $permissionId);
            }

            $exists = DB::table('roles_permissions')
                ->where('role_id', $role->id)
                ->where('permission_id', $rolePermissionId)
                ->exists();

            if (! $exists) {
                DB::table('roles_permissions')->insert([
                    'role_id'       => $role->id,
                    'permission_id' => $rolePermissionId,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $ids = DB::table('permissions')
            ->where('nom', 'modifier_utilisateur')
            ->pluck('id');

        if (Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
