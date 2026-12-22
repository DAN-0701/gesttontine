<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const PERMISSION = 'personnaliser_role';

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', self::PERMISSION)
            ->value('id');

        if ($permissionId === null) {
            DB::table('permissions')->insert([
                'association_id' => null,
                'nom' => self::PERMISSION,
                'description' => 'Personnaliser les permissions des rôles de l’association',
                'groupe' => 'administration',
                'est_defaut' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        $permissionIds = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', self::PERMISSION)
            ->pluck('id');

        if ($permissionIds->isEmpty()) {
            return;
        }

        foreach (['association_role_permissions', 'roles_permissions', 'user_permissions'] as $table) {
            if (Schema::hasTable($table)) {
                DB::table($table)->whereIn('permission_id', $permissionIds)->delete();
            }
        }

        DB::table('permissions')->whereIn('id', $permissionIds)->delete();
    }
};
