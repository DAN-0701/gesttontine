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

        $now = now();
        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'telecharger_documents_charte')
            ->value('id');

        if ($permissionId === null) {
            $permissionId = DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom' => 'telecharger_documents_charte',
                'description' => 'Télécharger les documents PDF de la charte et de l’organigramme',
                'groupe' => 'administration',
                'est_defaut' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (Schema::hasTable('roles_permissions') && Schema::hasTable('roles')) {
            $roles = DB::table('roles')
                ->whereRaw('LOWER(nom) = ?', ['administrateur'])
                ->get();

            foreach ($roles as $role) {
                DB::table('roles_permissions')->insertOrIgnore([
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionIds = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'telecharger_documents_charte')
            ->pluck('id');

        if ($permissionIds->isNotEmpty() && Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }
        if ($permissionIds->isNotEmpty() && Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $permissionIds)->delete();
        }

        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
