<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        // 1. Renommer le libellé OCR -> vérification des pièces d'identité
        DB::table('permissions')
            ->where('nom', 'membres.documents.verifier')
            ->update([
                'description' => 'Lancer la vérification des pièces d’identité',
                'updated_at' => now(),
            ]);

        // 2. Garantir l'attribution des 5 permissions documentaires au rôle global gestionnaire
        if (! Schema::hasTable('roles') || ! Schema::hasTable('roles_permissions')) {
            return;
        }

        $gestionnaireRoleId = DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->value('id');

        if (! $gestionnaireRoleId) {
            return;
        }

        $documentPermissions = [
            'membres.documents.televerser',
            'membres.documents.voir',
            'membres.documents.modifier',
            'membres.documents.verifier',
            'membres.documents.statut',
        ];

        $permissionIds = DB::table('permissions')
            ->whereIn('nom', $documentPermissions)
            ->pluck('id');

        foreach ($permissionIds as $permissionId) {
            $exists = DB::table('roles_permissions')
                ->where('role_id', $gestionnaireRoleId)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $exists) {
                DB::table('roles_permissions')->insert([
                    'role_id' => $gestionnaireRoleId,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->where('nom', 'membres.documents.verifier')
            ->update([
                'description' => 'Lancer la vérification OCR des pièces d’identité',
                'updated_at' => now(),
            ]);
    }
};
