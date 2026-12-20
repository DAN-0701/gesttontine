<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private array $permissions = [
        [
            'nom' => 'voir_abonnement',
            'description' => 'Voir l’abonnement de l’association',
            'groupe' => 'abonnements',
        ],
        [
            'nom' => 'renouveler_abonnement',
            'description' => 'Renouveler ou changer la formule de l’abonnement',
            'groupe' => 'abonnements',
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
                    ...$permission,
                    'est_defaut' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            } else {
                DB::table('permissions')->where('id', $permissionId)->update([
                    'description' => $permission['description'],
                    'groupe' => $permission['groupe'],
                    'est_defaut' => true,
                    'updated_at' => $now,
                ]);
            }

            $permissionIds[$permission['nom']] = (int) $permissionId;
        }

        DB::table('permissions')
            ->where('nom', 'voir_abonnement')
            ->update(['groupe' => 'abonnements', 'updated_at' => $now]);

        if (Schema::hasTable('roles') && Schema::hasTable('roles_permissions')) {
            foreach (DB::table('roles')->get() as $role) {
                if (strtolower(trim((string) $role->nom)) !== 'administrateur') {
                    continue;
                }

                foreach ($permissionIds as $permissionId) {
                    DB::table('roles_permissions')->insertOrIgnore([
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
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $permissionId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'renouveler_abonnement')
            ->value('id');

        if ($permissionId !== null) {
            foreach (['roles_permissions', 'user_permissions'] as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->where('permission_id', $permissionId)->delete();
                }
            }

            DB::table('permissions')->where('id', $permissionId)->delete();
        }

        DB::table('permissions')
            ->where('nom', 'voir_abonnement')
            ->update(['groupe' => 'administration', 'updated_at' => now()]);
    }
};
