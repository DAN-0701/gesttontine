<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const DEFAULT_ROLE_NAMES = ['administrateur', 'gestionnaire', 'tresorier'];

    public function up(): void
    {
        DB::transaction(function () {
            $baseRoles = DB::table('roles')
                ->whereNull('association_id')
                ->whereNull('deleted_at')
                ->whereIn('nom', self::DEFAULT_ROLE_NAMES)
                ->get();

            foreach ($baseRoles as $baseRole) {
                $associationRoles = DB::table('roles')
                    ->whereNotNull('association_id')
                    ->whereNull('deleted_at')
                    ->where('nom', $baseRole->nom)
                    ->where('description', $baseRole->description)
                    ->get();

                foreach ($associationRoles as $associationRole) {
                    $existingSettings = DB::table('association_role_settings')
                        ->where('association_id', $associationRole->association_id)
                        ->where('role_id', $baseRole->id)
                        ->first();

                    $localPermissions = DB::table('roles_permissions')
                        ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                        ->where('roles_permissions.role_id', $associationRole->id)
                        ->select('roles_permissions.permission_id', 'permissions.nom')
                        ->get();
                    $basePermissionNames = DB::table('roles_permissions')
                        ->join('permissions', 'permissions.id', '=', 'roles_permissions.permission_id')
                        ->where('roles_permissions.role_id', $baseRole->id)
                        ->pluck('permissions.nom')
                        ->map(fn ($name) => strtolower(trim((string) $name)))
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                    $localPermissionNames = $localPermissions
                        ->pluck('nom')
                        ->map(fn ($name) => strtolower(trim((string) $name)))
                        ->unique()
                        ->sort()
                        ->values()
                        ->all();
                    $wasCustomized = (bool) ($existingSettings->permissions_customized ?? false);
                    $permissionsDiffer = $localPermissionNames !== $basePermissionNames;
                    $customizePermissions = $wasCustomized || $permissionsDiffer;

                    if ($customizePermissions && ! $wasCustomized) {
                        $now = now();
                        $localPermissionIds = $localPermissions->pluck('permission_id')->unique()->all();

                        if ($localPermissionIds !== []) {
                            DB::table('association_role_permissions')->insertOrIgnore(
                                array_map(fn ($permissionId) => [
                                    'association_id' => $associationRole->association_id,
                                    'role_id' => $baseRole->id,
                                    'permission_id' => $permissionId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ], $localPermissionIds)
                            );
                        }
                    }

                    if ($existingSettings !== null) {
                        DB::table('association_role_settings')
                            ->where('id', $existingSettings->id)
                            ->update([
                                'permissions_customized' => $customizePermissions,
                                'updated_at' => now(),
                            ]);
                    } elseif ($customizePermissions || ! $associationRole->statut) {
                        DB::table('association_role_settings')->insert([
                            'association_id' => $associationRole->association_id,
                            'role_id' => $baseRole->id,
                            'actif' => (bool) $associationRole->statut,
                            'permissions_customized' => $customizePermissions,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    DB::table('users')
                        ->where('association_id', $associationRole->association_id)
                        ->where('role_id', $associationRole->id)
                        ->update(['role_id' => $baseRole->id]);

                    DB::table('roles')
                        ->where('id', $associationRole->id)
                        ->update(['deleted_at' => now(), 'updated_at' => now()]);
                }
            }
        });
    }

    public function down(): void
    {
        $baseRoles = DB::table('roles')
            ->whereNull('association_id')
            ->whereNull('deleted_at')
            ->whereIn('nom', self::DEFAULT_ROLE_NAMES)
            ->get();

        foreach ($baseRoles as $baseRole) {
            DB::table('roles')
                ->whereNotNull('association_id')
                ->where('nom', $baseRole->nom)
                ->where('description', $baseRole->description)
                ->whereNotNull('deleted_at')
                ->update(['deleted_at' => null, 'updated_at' => now()]);
        }
    }
};
