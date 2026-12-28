<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rattache les permissions granulaires *_plateforme au role global
 * platform_admin afin que la fiche role affiche l'ensemble du catalogue
 * plateforme et que la barre laterale de l'Administrateur Plateforme reflete
 * exactement les menus delegables.
 *
 * Le Super Administrateur reste seul a pouvoir retirer/verrouiller chaque
 * permission individuellement par compte via user_permissions.
 * Les roles associatifs (gestionnaire, etc.) ne sont jamais touches.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles') || ! Schema::hasTable('permissions') || ! Schema::hasTable('roles_permissions')) {
            return;
        }

        $roleId = DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->whereNull('deleted_at')
            ->value('id');

        if (! $roleId) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'like', '%_plateforme')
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

    public function down(): void
    {
        // Migration additive : pas de suppression destructive automatique.
    }
};
