<?php

namespace Database\Seeders;

use App\Models\Users;
use App\Services\TemporaryPasswordService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Association\Models\Association;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\UserPermission;

/**
 * Seeder idempotent des comptes de démonstration (environnement local/recette).
 * Aucun mot de passe en clair n'est stocké ni journalisé.
 */
class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $statutActif = StatutUser::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('code_statut', 'actif')
            ->first();

        $temporaryPasswords = app(TemporaryPasswordService::class);

        // 1. Super Administrateur
        $superEmail = (string) env('DEMO_SUPERADMIN_EMAIL', 'superadmin.demo@gesttontine.local');
        if (! Users::withoutGlobalScopes()->where('email', $superEmail)->exists()) {
            $super = Users::create([
                'association_id' => null,
                'is_super_admin' => true,
                'role_id' => null,
                'statut_id' => $statutActif?->id,
                'name' => 'Super Administrateur Démo',
                'email' => $superEmail,
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => 'super_admin',
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);
            $temporaryPasswords->issue($super);
        }

        // 2. Administrateur Plateforme (délégation limitée)
        $platformRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->first();

        $platformEmail = (string) env('DEMO_PLATFORM_ADMIN_EMAIL', 'platform.demo@gesttontine.local');
        if (! Users::withoutGlobalScopes()->where('email', $platformEmail)->exists()) {
            $platform = Users::create([
                'association_id' => null,
                'is_super_admin' => false,
                'role_id' => $platformRole?->id,
                'statut_id' => $statutActif?->id,
                'name' => 'Administrateur Plateforme Démo',
                'email' => $platformEmail,
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => 'platform_admin',
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);

            $delegated = Permission::withoutGlobalScopes()
                ->whereNull('association_id')
                ->whereIn('nom', ['gerer_associations_plateforme', 'voir_membres', 'voir_cycles'])
                ->pluck('id');

            foreach ($delegated as $permId) {
                UserPermission::updateOrCreate(
                    ['user_id' => $platform->id, 'permission_id' => $permId],
                    [
                        'association_id' => null,
                        'autorise' => true,
                        'locked_by_superadmin' => true,
                    ]
                );
            }

            $temporaryPasswords->issue($platform);
        }

        // 3. Association de démonstration + Gestionnaire + Responsable des opérations
        $demoAssoc = Association::firstOrCreate(
            ['nom' => (string) env('DEMO_ASSOCIATION_NAME', 'Association Démonstration')],
            ['statut' => 'en_activite']
        );

        $gestionnaireRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->first();

        $gestionnaireEmail = (string) env('DEMO_GESTIONNAIRE_EMAIL', 'gestionnaire.demo@gesttontine.local');
        if (! Users::withoutGlobalScopes()->where('email', $gestionnaireEmail)->exists()) {
            $gestionnaire = Users::create([
                'association_id' => $demoAssoc->id,
                'is_super_admin' => false,
                'role_id' => $gestionnaireRole?->id,
                'statut_id' => $statutActif?->id,
                'name' => 'Gestionnaire Démo',
                'email' => $gestionnaireEmail,
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => 'gestionnaire',
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);
            $temporaryPasswords->issue($gestionnaire);
        }

        $responsableRole = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', 'responsable_operations')
            ->first();

        $responsableEmail = (string) env('DEMO_RESPONSABLE_EMAIL', 'responsable.demo@gesttontine.local');
        if (! Users::withoutGlobalScopes()->where('email', $responsableEmail)->exists()) {
            $responsable = Users::create([
                'association_id' => $demoAssoc->id,
                'is_super_admin' => false,
                'role_id' => $responsableRole?->id,
                'statut_id' => $statutActif?->id,
                'name' => 'Responsable Opérations Démo',
                'email' => $responsableEmail,
                'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
                'role' => 'responsable_operations',
                'force_password_change' => true,
                'mfa_enabled' => true,
            ]);
            $temporaryPasswords->issue($responsable);
        }
    }
}
