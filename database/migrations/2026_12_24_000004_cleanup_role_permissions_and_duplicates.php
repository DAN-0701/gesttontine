<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nettoie les permissions plateforme (*_plateforme) attachées par erreur aux
 * rôles associatifs (notamment gestionnaire), dédoublonne roles_permissions et
 * ajoute un index unique (role_id, permission_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('roles_permissions') || ! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        DB::transaction(function () {
            $platformPermIds = DB::table('permissions')
                ->where('nom', 'like', '%_plateforme')
                ->pluck('id')
                ->all();

            $platformRoleIds = DB::table('roles')
                ->whereNull('association_id')
                ->where('nom', 'platform_admin')
                ->pluck('id')
                ->all();

            if (! empty($platformPermIds)) {
                // 1. Retirer les permissions *_plateforme de tous les rôles sauf platform_admin
                $deleteQuery = DB::table('roles_permissions')
                    ->whereIn('permission_id', $platformPermIds);

                if (! empty($platformRoleIds)) {
                    $deleteQuery->whereNotIn('role_id', $platformRoleIds);
                }

                $deleteQuery->delete();

                // 2. Retirer toute permission *_plateforme des personnalisations associatives
                if (Schema::hasTable('association_role_permissions')) {
                    DB::table('association_role_permissions')
                        ->whereIn('permission_id', $platformPermIds)
                        ->delete();
                }

                // 3. Retirer toute permission *_plateforme attribuée à un utilisateur d'association
                if (Schema::hasTable('user_permissions') && Schema::hasTable('users')) {
                    $associationUserIds = DB::table('users')
                        ->whereNotNull('association_id')
                        ->pluck('id')
                        ->all();

                    if (! empty($associationUserIds)) {
                        DB::table('user_permissions')
                            ->whereIn('permission_id', $platformPermIds)
                            ->whereIn('user_id', $associationUserIds)
                            ->delete();
                    }
                }
            }

            // 4. Dédoublonner roles_permissions en conservant l'id le plus petit
            $duplicates = DB::table('roles_permissions')
                ->select('role_id', 'permission_id', DB::raw('MIN(id) as keep_id'), DB::raw('COUNT(*) as cnt'))
                ->groupBy('role_id', 'permission_id')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            foreach ($duplicates as $dup) {
                DB::table('roles_permissions')
                    ->where('role_id', $dup->role_id)
                    ->where('permission_id', $dup->permission_id)
                    ->where('id', '!=', $dup->keep_id)
                    ->delete();
            }
        });

        // 5. Ajouter un index unique pour empêcher tout futur doublon
        if (! $this->hasUniqueRolePermissionIndex()) {
            Schema::table('roles_permissions', function (Blueprint $table) {
                $table->unique(['role_id', 'permission_id'], 'roles_permissions_role_permission_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('roles_permissions') && $this->hasUniqueRolePermissionIndex()) {
            Schema::table('roles_permissions', function (Blueprint $table) {
                $table->dropUnique('roles_permissions_role_permission_unique');
            });
        }
    }

    private function hasUniqueRolePermissionIndex(): bool
    {
        try {
            $indexes = Schema::getIndexes('roles_permissions');
            foreach ($indexes as $index) {
                if (($index['unique'] ?? false) && ($index['columns'] ?? []) === ['role_id', 'permission_id']) {
                    return true;
                }
            }
        } catch (\Throwable) {
            return false;
        }

        return false;
    }
};
