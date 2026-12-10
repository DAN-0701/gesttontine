<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permission de consultation du journal « Modifications du système »
     * côté association. Elle donne accès à un écran strictement cloisonné :
     * seuls les journaux de l'association de l'utilisateur sont visibles.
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
            ->where('nom', 'voir_journal_audit')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom'            => 'voir_journal_audit',
                'description'    => 'Voir le journal des modifications de l\'association',
                'groupe'         => 'administration',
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
            $roleName = strtolower(trim((string) $role->nom));
            if ($roleName !== 'administrateur') {
                continue;
            }

            // Préférer la copie de la permission propre à l'association quand
            // elle existe, pour rester cohérent avec l'écran Rôles & Droits.
            $rolePermissionId = $permissionId;
            if ($role->association_id !== null) {
                $rolePermissionId = (int) (DB::table('permissions')
                    ->where('association_id', $role->association_id)
                    ->where('nom', 'voir_journal_audit')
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
            ->where('nom', 'voir_journal_audit')
            ->pluck('id');

        if (Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
