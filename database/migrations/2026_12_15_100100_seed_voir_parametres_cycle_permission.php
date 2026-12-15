<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Permission de consultation seule des paramètres de création d'un cycle. */
    private const PERMISSION_NAME = 'voir_parametres_cycle';

    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles') || ! Schema::hasTable('roles_permissions')) {
            return;
        }

        $now = now();
        $globalId = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', self::PERMISSION_NAME)
            ->value('id');

        if ($globalId === null) {
            $globalId = DB::table('permissions')->insertGetId([
                'association_id' => null,
                'nom' => self::PERMISSION_NAME,
                'description' => 'Voir les paramètres de création d\'un cycle (lecture seule)',
                'groupe' => 'cycles',
                'est_defaut' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Chaque association dispose de sa copie locale pour que l'écran
        // Rôles & Droits coche la permission réellement rattachée au rôle.
        $associationIds = DB::table('associations')->pluck('id');
        foreach ($associationIds as $associationId) {
            $exists = DB::table('permissions')
                ->where('association_id', $associationId)
                ->where('nom', self::PERMISSION_NAME)
                ->exists();

            if (! $exists) {
                DB::table('permissions')->insert([
                    'association_id' => $associationId,
                    'nom' => self::PERMISSION_NAME,
                    'description' => 'Voir les paramètres de création d\'un cycle (lecture seule)',
                    'groupe' => 'cycles',
                    'est_defaut' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Les rôles qui peuvent déjà créer des cycles peuvent aussi en consulter
        // les paramètres ; les autres pourront en bénéficier via l'attribution
        // individuelle ou l'édition de leur rôle.
        $roles = DB::table('roles')->get();
        foreach ($roles as $role) {
            $permissionId = null;
            if ($role->association_id !== null) {
                $permissionId = DB::table('permissions')
                    ->where('association_id', $role->association_id)
                    ->where('nom', self::PERMISSION_NAME)
                    ->value('id');
            }
            $permissionId = $permissionId ?: (int) $globalId;

            $canCreate = DB::table('roles_permissions')
                ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                ->where('roles_permissions.role_id', $role->id)
                ->where('permissions.nom', 'creer_cycle')
                ->exists();

            $isAdmin = strtolower(trim((string) $role->nom)) === 'administrateur';

            if (! ($canCreate || $isAdmin)) {
                continue;
            }

            $alreadyAttached = DB::table('roles_permissions')
                ->where('role_id', $role->id)
                ->where('permission_id', $permissionId)
                ->exists();

            if (! $alreadyAttached) {
                DB::table('roles_permissions')->insert([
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

        $ids = DB::table('permissions')->where('nom', self::PERMISSION_NAME)->pluck('id')->all();

        if (! empty($ids) && Schema::hasTable('roles_permissions')) {
            DB::table('roles_permissions')->whereIn('permission_id', $ids)->delete();
        }
        if (! empty($ids) && Schema::hasTable('user_permissions')) {
            DB::table('user_permissions')->whereIn('permission_id', $ids)->delete();
        }

        DB::table('permissions')->whereIn('id', $ids)->delete();
    }
};
