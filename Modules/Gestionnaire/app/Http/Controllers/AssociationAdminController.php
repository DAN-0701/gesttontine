<?php

namespace Modules\Gestionnaire\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Modules\Association\Models\Association;
use Modules\Association\Models\AssociationDevise;
use Modules\Association\Models\AssociationMoyenPaiement;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\CategorieMembre;
use Modules\Association\Models\Charte;
use Modules\Association\Models\Devise;
use Modules\Association\Models\ModeleCaution;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\ParametrePenalite;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\Permission;
use Modules\Association\Models\ReglePenalite;
use Modules\Association\Models\Role;
use Modules\Association\Models\RolePermission;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\TypePieceIdentite;
use Modules\Association\Models\UserPermission;

class AssociationAdminController extends Controller
{
    private function checkAssociationAdmin()
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }
        if (! $user->isAssociationAdmin()) {
            abort(403, 'Accès réservé aux administrateurs de l\'association.');
        }
    }

    private function requireAssociationId(): int
    {
        $assocId = Auth::user()?->effectiveAssociationId();
        abort_unless($assocId !== null, 403, 'Aucune association active n’est sélectionnée.');

        return (int) $assocId;
    }

    private function checkRoleCustomizationPermission(): void
    {
        $user = Auth::user();
        abort_unless($user, 401);
        abort_unless($user->hasPermission('personnaliser_role'), 403, 'La permission personnaliser_role est requise.');
    }

    /**
     * Autorise un administrateur d'association ou un utilisateur disposant
     * explicitement de l'une des permissions demandées (logique OU).
     */
    private function checkPermissionOrAdmin(string ...$permissions)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }
        // hasPermission() tient compte des verrouillages du Super Admin :
        // l'administrateur d'association ne peut pas les contourner.
        if (method_exists($user, 'hasPermission')) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return;
                }
            }
        }
        abort(403, "Action non autorisée : permission '".implode(' ou ', $permissions)."' requise.");
    }

    /**
     * Journalise une modification effectuée depuis l'administration de
     * l'association, afin qu'elle apparaisse dans « Modifications du système ».
     */
    private function logAudit(string $action, ?string $modelType = null, $modelId = null, ?array $anciennes = null, ?array $nouvelles = null): void
    {
        AuditLog::create([
            'association_id' => Auth::user()?->effectiveAssociationId(),
            'user_id' => Auth::id(),
            'action' => $action,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'anciennes_valeurs' => $anciennes,
            'nouvelles_valeurs' => $nouvelles,
            'ip_address' => request()->ip(),
        ]);
    }

    /**
     * @param  list<int|string>  $permissionIds
     */
    private function assertNoPlatformPermissions(array $permissionIds): void
    {
        if ($permissionIds === []) {
            return;
        }

        $hasPlatformPermission = Permission::withoutGlobalScopes()
            ->whereIn('id', $permissionIds)
            ->where(function ($q) {
                $q->where('nom', 'like', '%_plateforme')
                    ->orWhere('nom', 'like', 'plateforme.%');
            })
            ->exists();

        if ($hasPlatformPermission) {
            abort(403, "L'attribution de permissions de niveau plateforme est réservée au Super Administrateur.");
        }
    }

    private function assertRoleNotReserved(Role $role): void
    {
        $nom = strtolower((string) $role->nom);
        if ($role->association_id === null && in_array($nom, ['platform_admin', 'super_admin'], true)) {
            abort(403, 'La gestion des rôles réservés à la plateforme est interdite dans cet écran.');
        }
    }

    /**
     * Gérer les Rôles de l'association
     */
    public function roles()
    {
        $this->checkPermissionOrAdmin('voir_roles');
        $assocId = $this->requireAssociationId();

        // withoutGlobalScopes() est indispensable : le scope d'association
        // masque les rôles et permissions globaux nécessaires à l'affichage.
        $localRoles = Role::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->whereNull('deleted_at')
            ->whereNotIn('nom', ['platform_admin', 'super_admin'])
            ->with(['permissions' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()
            ->map(function ($role) {
                $role->is_global = false;
                $role->association_actif = (bool) $role->statut;

                return $role;
            });

        $permissions = Permission::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->orderByDesc('association_id')
            ->get()
            ->unique('nom')
            ->values();
        $permissionsByName = $permissions->keyBy('nom');

        $globalRoles = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->whereNotIn('nom', ['platform_admin', 'super_admin'])
            ->whereNull('deleted_at')
            ->with(['permissions' => fn ($q) => $q->withoutGlobalScopes()])
            ->get()
            ->map(function ($role) use ($assocId, $permissionsByName) {
                $associationSettings = DB::table('association_role_settings')
                    ->where('association_id', $assocId)
                    ->where('role_id', $role->id)
                    ->first();
                $role->is_global = true;
                $role->association_actif = $associationSettings === null || (bool) $associationSettings->actif;
                $role->permissions_customized = (bool) ($associationSettings->permissions_customized ?? false);

                if ($role->permissions_customized) {
                    $permissionIds = DB::table('association_role_permissions')
                        ->where('association_id', $assocId)
                        ->where('role_id', $role->id)
                        ->pluck('permission_id');
                    $role->setRelation('permissions', Permission::withoutGlobalScopes()
                        ->whereIn('id', $permissionIds)
                        ->get());
                } else {
                    $role->setRelation('permissions', $role->permissions
                        ->map(fn ($permission) => $permissionsByName->get($permission->nom) ?? $permission)
                        ->values());
                }

                return $role;
            });

        $roles = $localRoles->concat($globalRoles)->values();

        return Inertia::render('Administration/Roles/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
            'canCustomizeRoles' => Auth::user()->hasPermission('personnaliser_role'),
            'canManageRoles' => Auth::user()->isAssociationAdmin(),
        ]);
    }

    public function storeRole(Request $request)
    {
        $this->checkAssociationAdmin();
        $assocId = $this->requireAssociationId();

        $validated = $request->validate([
            'nom' => 'required|string|max:100',
            'description' => 'nullable|string',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        $nom = strtolower(trim($validated['nom']));
        if (in_array($nom, ['platform_admin', 'super_admin'], true)) {
            abort(403, 'La création de rôles réservés à la plateforme est interdite.');
        }
        $this->assertNoPlatformPermissions($validated['permission_ids'] ?? []);

        $role = Role::create([
            'association_id' => $assocId,
            'nom' => $nom,
            'description' => $validated['description'] ?? null,
            'statut' => true,
            'est_defaut' => false,
        ]);

        if (! empty($validated['permission_ids'])) {
            foreach ($validated['permission_ids'] as $permId) {
                RolePermission::create([
                    'role_id' => $role->id,
                    'permission_id' => $permId,
                ]);
            }
        }

        $this->logAudit('creation_role', 'Role', $role->id, null, [
            'nom' => $role->nom,
            'permission_ids' => $validated['permission_ids'] ?? [],
        ]);

        return back()->with('success', 'Rôle créé avec succès.');
    }

    public function updateRolePermissions(Request $request, Role $role)
    {
        $this->checkRoleCustomizationPermission();
        $assocId = $this->requireAssociationId();

        if ($role->association_id !== $assocId) {
            abort(403);
        }
        $this->assertRoleNotReserved($role);

        $validated = $request->validate([
            'permission_ids' => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);
        $this->assertNoPlatformPermissions($validated['permission_ids']);

        $anciensIds = RolePermission::where('role_id', $role->id)->pluck('permission_id')->all();

        // Synchroniser
        RolePermission::where('role_id', $role->id)->delete();
        foreach ($validated['permission_ids'] as $permId) {
            RolePermission::create([
                'role_id' => $role->id,
                'permission_id' => $permId,
            ]);
        }

        $this->logAudit('modification_permissions_role', 'Role', $role->id, [
            'permission_ids' => $anciensIds,
        ], [
            'permission_ids' => $validated['permission_ids'],
        ]);

        return back()->with('success', 'Permissions du rôle mises à jour.');
    }

    public function updateRole(Request $request, Role $role)
    {
        $this->checkRoleCustomizationPermission();
        $assocId = $this->requireAssociationId();

        if ($role->association_id !== $assocId) {
            abort(403);
        }
        $this->assertRoleNotReserved($role);

        $validated = $request->validate([
            'nom' => 'required|string|max:100',
            'description' => 'nullable|string',
            'permission_ids' => 'present|array',
            'permission_ids.*' => 'exists:permissions,id',
        ]);

        $nom = strtolower(trim($validated['nom']));
        if (in_array($nom, ['platform_admin', 'super_admin'], true)) {
            abort(403, 'Le nom de rôle réservé à la plateforme est interdit.');
        }
        $this->assertNoPlatformPermissions($validated['permission_ids']);

        $anciennes = [
            'nom' => $role->nom,
            'description' => $role->description,
        ];

        $role->update([
            'nom' => $nom,
            'description' => $validated['description'] ?? null,
        ]);

        RolePermission::where('role_id', $role->id)->delete();
        foreach ($validated['permission_ids'] as $permId) {
            RolePermission::create([
                'role_id' => $role->id,
                'permission_id' => $permId,
            ]);
        }

        $this->logAudit('modification_role', 'Role', $role->id, $anciennes, [
            'nom' => $role->nom,
            'description' => $role->description,
            'permission_ids' => $validated['permission_ids'],
        ]);

        return back()->with('success', 'Rôle modifié avec succès.');
    }

    public function toggleRole(Role $role)
    {
        $this->checkAssociationAdmin();
        $assocId = $this->requireAssociationId();

        if ($role->association_id !== $assocId) {
            abort(403);
        }
        $this->assertRoleNotReserved($role);

        $role->update(['statut' => ! $role->statut]);
        $etat = $role->statut ? 'activé' : 'suspendu';

        $this->logAudit($role->statut ? 'activation_role' : 'suspension_role', 'Role', $role->id, null, [
            'nom' => $role->nom,
            'statut' => (bool) $role->statut,
        ]);

        return back()->with('success', "Le rôle « {$role->nom} » a été {$etat}.");
    }

    public function toggleBaseRole(int $roleId)
    {
        $this->checkAssociationAdmin();
        $assocId = $this->requireAssociationId();

        $role = Role::withoutGlobalScopes()
            ->whereKey($roleId)
            ->whereNull('association_id')
            ->whereNull('deleted_at')
            ->firstOrFail();

        $this->assertRoleNotReserved($role);
        abort_unless($role->statut, 403, 'Ce rôle est désactivé sur la plateforme.');

        $currentStatus = DB::table('association_role_settings')
            ->where('association_id', $assocId)
            ->where('role_id', $role->id)
            ->value('actif');
        $newStatus = ! ($currentStatus === null || (bool) $currentStatus);

        DB::table('association_role_settings')->updateOrInsert(
            ['association_id' => $assocId, 'role_id' => $role->id],
            ['actif' => $newStatus, 'created_at' => now(), 'updated_at' => now()]
        );

        $this->logAudit('modification_disponibilite_role_global', 'Role', $role->id, [
            'association_actif' => ! $newStatus,
        ], [
            'association_actif' => $newStatus,
        ]);

        return back()->with('success', $newStatus
            ? "Le rôle de base « {$role->nom} » est disponible pour l'association."
            : "Le rôle de base « {$role->nom} » a été désactivé pour l'association.");
    }

    public function updateBaseRolePermissions(Request $request, int $roleId)
    {
        $this->checkRoleCustomizationPermission();
        $assocId = $this->requireAssociationId();

        $role = Role::withoutGlobalScopes()
            ->whereKey($roleId)
            ->whereNull('association_id')
            ->whereNull('deleted_at')
            ->firstOrFail();
        $this->assertRoleNotReserved($role);

        $validated = $request->validate([
            'permission_ids' => 'present|array',
            'permission_ids.*' => 'integer|distinct',
        ]);
        $permissionIds = array_map('intval', $validated['permission_ids']);
        $this->assertNoPlatformPermissions($permissionIds);

        $allowedPermissionCount = Permission::withoutGlobalScopes()
            ->whereIn('id', $permissionIds)
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->where(function ($query) use ($assocId) {
                $query->whereNull('association_id')->orWhere('association_id', $assocId);
            })
            ->count();

        if ($allowedPermissionCount !== count($permissionIds)) {
            throw ValidationException::withMessages([
                'permission_ids' => 'Une ou plusieurs permissions ne sont pas disponibles pour cette association.',
            ]);
        }

        $previousPermissionIds = DB::table('association_role_permissions')
            ->where('association_id', $assocId)
            ->where('role_id', $role->id)
            ->pluck('permission_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        DB::transaction(function () use ($assocId, $role, $permissionIds) {
            DB::table('association_role_settings')->updateOrInsert(
                ['association_id' => $assocId, 'role_id' => $role->id],
                ['permissions_customized' => true, 'created_at' => now(), 'updated_at' => now()]
            );

            DB::table('association_role_permissions')
                ->where('association_id', $assocId)
                ->where('role_id', $role->id)
                ->delete();

            if ($permissionIds !== []) {
                $now = now();
                DB::table('association_role_permissions')->insert(array_map(
                    fn ($permissionId) => [
                        'association_id' => $assocId,
                        'role_id' => $role->id,
                        'permission_id' => $permissionId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ],
                    $permissionIds
                ));
            }
        });

        $this->logAudit('personnalisation_permissions_role_global', 'Role', $role->id, [
            'permission_ids' => $previousPermissionIds,
        ], [
            'permission_ids' => $permissionIds,
        ]);

        return back()->with('success', "Les permissions du rôle de base « {$role->nom} » ont été personnalisées pour l'association.");
    }

    public function resetBaseRolePermissions(int $roleId)
    {
        $this->checkRoleCustomizationPermission();
        $assocId = $this->requireAssociationId();

        $role = Role::withoutGlobalScopes()
            ->whereKey($roleId)
            ->whereNull('association_id')
            ->whereNull('deleted_at')
            ->firstOrFail();
        $this->assertRoleNotReserved($role);

        DB::transaction(function () use ($assocId, $role) {
            DB::table('association_role_permissions')
                ->where('association_id', $assocId)
                ->where('role_id', $role->id)
                ->delete();

            DB::table('association_role_settings')
                ->where('association_id', $assocId)
                ->where('role_id', $role->id)
                ->update(['permissions_customized' => false, 'updated_at' => now()]);
        });

        $this->logAudit('reinitialisation_permissions_role_global', 'Role', $role->id);

        return back()->with('success', "Les permissions du rôle de base « {$role->nom} » ont été restaurées.");
    }

    /**
     * Gérer les Statuts des membres
     */
    public function statutsMembres()
    {
        $this->checkPermissionOrAdmin('voir_statuts_membres');
        $assocId = Auth::user()->effectiveAssociationId();

        $all = StatutMembre::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderBy('id')
            ->get();

        $globals = $all->whereNull('association_id')->values();
        $locals = $all->whereNotNull('association_id')->keyBy('code_statut');

        $statuts = collect();

        foreach ($globals as $global) {
            $local = $locals->get($global->code_statut);
            $effective = clone $global;
            $effective->id = $local ? $local->id : $global->id;
            $effective->source_id = $global->id;
            $effective->override_id = $local?->id;
            $effective->actif = $global->actif ? ($local ? (bool) $local->actif : true) : false;
            $effective->description_statut = $local && $local->description_statut ? $local->description_statut : $global->description_statut;
            $effective->peut_modifier = false;
            $effective->peut_personnaliser = (bool) $global->actif; // personnaliser la description pour cette association
            $effective->peut_toggle = (bool) $global->actif;
            $effective->est_global = true;
            $effective->global_actif = (bool) $global->actif;
            $effective->personnalise = (bool) $local;
            $statuts->push($effective);
        }

        foreach ($locals as $code => $local) {
            $hasGlobal = $globals->firstWhere('code_statut', $code);
            if ($hasGlobal) {
                continue;
            }
            $local->peut_modifier = (int) $local->association_id === (int) $assocId;
            $local->peut_personnaliser = false;
            $local->peut_toggle = (int) $local->association_id === (int) $assocId;
            $local->est_global = false;
            $local->global_actif = true;
            $local->personnalise = true;
            $statuts->push($local);
        }

        $allCategories = CategorieMembre::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderBy('id')
            ->get();

        $catGlobals = $allCategories->whereNull('association_id')->values();
        $catLocals = $allCategories->whereNotNull('association_id')->keyBy('code_categorie');
        $categories = collect();

        foreach ($catGlobals as $global) {
            $local = $catLocals->get($global->code_categorie);
            $effective = clone $global;
            $effective->id = $local ? $local->id : $global->id;
            $effective->source_id = $global->id;
            $effective->override_id = $local?->id;
            $effective->actif = $global->actif ? ($local ? (bool) $local->actif : true) : false;
            $effective->nom = $local && $local->nom ? $local->nom : $global->nom;
            $effective->description = $local && $local->description !== null ? $local->description : $global->description;
            $effective->peut_modifier = false;
            $effective->peut_personnaliser = (bool) $global->actif;
            $effective->peut_toggle = (bool) $global->actif;
            $effective->est_global = true;
            $effective->global_actif = (bool) $global->actif;
            $effective->personnalise = (bool) $local;
            $categories->push($effective);
        }

        foreach ($catLocals as $code => $local) {
            if ($catGlobals->firstWhere('code_categorie', $code)) {
                continue;
            }
            $local->peut_modifier = (int) $local->association_id === (int) $assocId;
            $local->peut_personnaliser = false;
            $local->peut_toggle = (int) $local->association_id === (int) $assocId;
            $local->est_global = false;
            $local->global_actif = true;
            $local->personnalise = true;
            $categories->push($local);
        }

        return Inertia::render('Administration/StatutsMembres/Index', [
            'statuts' => $statuts->values(),
            'categories' => $categories->values(),
        ]);
    }

    public function storeCategorieMembre(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'code_categorie' => 'required|string|max:50',
            'nom' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $code = strtolower(trim($validated['code_categorie']));
        $exists = CategorieMembre::withoutGlobalScopes()
            ->where('code_categorie', $code)
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->exists();

        if ($exists) {
            return back()->withErrors([
                'code_categorie' => 'Ce code de catégorie existe déjà.',
            ]);
        }

        $modele = CategorieMembre::create([
            'association_id' => $assocId,
            'code_categorie' => $code,
            'nom' => trim($validated['nom']),
            'description' => $validated['description'] ?? null,
            'est_defaut' => false,
            'actif' => true,
        ]);

        $this->logAudit('creation_categorie_membre', 'CategorieMembre', $modele->id, null, [
            'code_categorie' => $modele->code_categorie,
            'nom' => $modele->nom,
        ]);

        return back()->with('success', 'Nouvelle catégorie de membre ajoutée.');
    }

    public function updateCategorieMembre(Request $request, $categorie)
    {
        $this->checkPermissionOrAdmin('modifier_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = CategorieMembre::withoutGlobalScopes()->findOrFail($categorie);

        $validated = $request->validate([
            'code_categorie' => 'required|string|max:50',
            'nom' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        if ($modele->association_id === null) {
            $local = CategorieMembre::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_categorie', $modele->code_categorie)
                ->first();

            $anciennes = [
                'nom' => $local?->nom ?? $modele->nom,
                'description' => $local?->description ?? $modele->description,
            ];

            if ($local) {
                $local->update([
                    'nom' => trim($validated['nom']),
                    'description' => $validated['description'] ?? null,
                ]);
                $cible = $local;
            } else {
                $cible = CategorieMembre::create([
                    'association_id' => $assocId,
                    'code_categorie' => $modele->code_categorie,
                    'nom' => trim($validated['nom']),
                    'description' => $validated['description'] ?? null,
                    'est_defaut' => false,
                    'actif' => (bool) $modele->actif,
                ]);
            }

            $this->logAudit('personnalisation_categorie_membre', 'CategorieMembre', $cible->id, $anciennes, [
                'nom' => $cible->nom,
                'description' => $cible->description,
            ]);

            return back()->with('success', 'Catégorie personnalisée pour votre association.');
        }

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403, 'Accès refusé.');
        }

        $anciennes = [
            'code_categorie' => $modele->code_categorie,
            'nom' => $modele->nom,
            'description' => $modele->description,
        ];

        $modele->update([
            'code_categorie' => strtolower(trim($validated['code_categorie'])),
            'nom' => trim($validated['nom']),
            'description' => $validated['description'] ?? null,
        ]);

        $this->logAudit('modification_categorie_membre', 'CategorieMembre', $modele->id, $anciennes, [
            'code_categorie' => $modele->code_categorie,
            'nom' => $modele->nom,
            'description' => $modele->description,
        ]);

        return back()->with('success', 'Catégorie mise à jour.');
    }

    public function toggleCategorieMembre($categorie)
    {
        $this->checkPermissionOrAdmin('modifier_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = CategorieMembre::withoutGlobalScopes()->findOrFail($categorie);

        if ($modele->association_id === null) {
            if (! $modele->actif) {
                return back()->with('error', 'Cette catégorie est désactivée par la plateforme.');
            }

            $local = CategorieMembre::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_categorie', $modele->code_categorie)
                ->first();

            if ($local) {
                $local->update(['actif' => ! $local->actif]);
            } else {
                CategorieMembre::create([
                    'association_id' => $assocId,
                    'code_categorie' => $modele->code_categorie,
                    'nom' => $modele->nom,
                    'description' => $modele->description,
                    'est_defaut' => false,
                    'actif' => false,
                ]);
            }

            return back()->with('success', 'Statut de la catégorie mis à jour pour votre association.');
        }

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403, 'Accès refusé.');
        }

        $modele->update(['actif' => ! $modele->actif]);

        return back()->with('success', 'Statut de la catégorie mis à jour.');
    }

    public function storeStatutMembre(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'code_statut' => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        $modele = StatutMembre::create([
            'association_id' => $assocId,
            'code_statut' => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
            'est_defaut' => false,
            'actif' => true,
        ]);

        $this->logAudit('creation_statut_membre', 'StatutMembre', $modele->id, null, [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ]);

        return back()->with('success', 'Nouveau statut membre ajouté.');
    }

    public function updateStatutMembre(Request $request, $statut)
    {
        $this->checkPermissionOrAdmin('modifier_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = StatutMembre::withoutGlobalScopes()->findOrFail($statut);

        $validated = $request->validate([
            'code_statut' => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        if ($modele->association_id === null) {
            // Personnalisation d'un statut de base pour cette association (le code reste celui de la base).
            $local = StatutMembre::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_statut', $modele->code_statut)
                ->first();

            $payload = [
                'association_id' => $assocId,
                'code_statut' => $modele->code_statut,
                'description_statut' => $validated['description_statut'],
                'est_defaut' => false,
                'actif' => $local ? (bool) $local->actif : (bool) $modele->actif,
            ];

            if ($local) {
                $anciennes = $local->only(['code_statut', 'description_statut']);
                $local->update(['description_statut' => $validated['description_statut']]);
                $modele = $local;
            } else {
                $anciennes = ['code_statut' => $modele->code_statut, 'description_statut' => $modele->description_statut];
                $modele = StatutMembre::create($payload);
            }

            $this->logAudit('personnalisation_statut_membre', 'StatutMembre', $modele->id, $anciennes, [
                'code_statut' => $modele->code_statut,
                'description_statut' => $modele->description_statut,
            ]);

            return back()->with('success', 'Statut de base personnalisé pour votre association.');
        }

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403, 'Seuls les statuts personnalisés de votre association peuvent être modifiés.');
        }

        $anciennes = [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ];

        $modele->update([
            'code_statut' => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
        ]);

        $this->logAudit(
            'modification_statut_membre',
            'StatutMembre',
            $modele->id,
            $anciennes,
            ['code_statut' => $modele->code_statut, 'description_statut' => $modele->description_statut]
        );

        return back()->with('success', 'Statut membre mis à jour.');
    }

    public function toggleStatutMembre($statut)
    {
        $this->checkPermissionOrAdmin('modifier_statut_membre');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = StatutMembre::withoutGlobalScopes()->findOrFail($statut);

        if ((int) $modele->association_id === (int) $assocId) {
            $global = StatutMembre::withoutGlobalScopes()
                ->whereNull('association_id')
                ->where('code_statut', $modele->code_statut)
                ->first();
            if ($global && ! $global->actif && ! $modele->actif) {
                return back()->withErrors(['statut' => 'Ce statut de base a été désactivé par la plateforme et ne peut pas être activé.']);
            }
            $modele->update(['actif' => ! $modele->actif]);
        } elseif ($modele->association_id === null) {
            if (! $modele->actif) {
                return back()->withErrors(['statut' => 'Ce statut de base a été désactivé par la plateforme et ne peut pas être activé.']);
            }
            $local = StatutMembre::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_statut', $modele->code_statut)
                ->first();

            if ($local) {
                if (! $modele->actif && ! $local->actif) {
                    return back()->withErrors(['statut' => 'Ce statut de base a été désactivé par la plateforme et ne peut pas être activé.']);
                }
                $local->update(['actif' => ! $local->actif]);
                $modele = $local;
            } else {
                $modele = StatutMembre::create([
                    'association_id' => $assocId,
                    'code_statut' => $modele->code_statut,
                    'description_statut' => $modele->description_statut,
                    'est_defaut' => false,
                    'actif' => false,
                ]);
            }
        } else {
            abort(403, 'Action non autorisée.');
        }

        $this->logAudit(
            $modele->actif ? 'activation_statut_membre' : 'desactivation_statut_membre',
            'StatutMembre',
            $modele->id,
            null,
            ['code_statut' => $modele->code_statut, 'actif' => (bool) $modele->actif, 'association_id' => $assocId]
        );

        return back()->with('success', $modele->actif
            ? 'Statut membre activé pour votre association.'
            : 'Statut membre désactivé pour votre association. Il reste conservé mais n\'apparaît plus dans les formulaires.');
    }

    /**
     * Gérer les Statuts des utilisateurs
     */
    public function statutsUsers()
    {
        $this->checkPermissionOrAdmin('voir_statuts_utilisateurs');
        $assocId = Auth::user()->effectiveAssociationId();

        $all = StatutUser::withoutGlobalScopes()->where(function ($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })
            ->orderBy('id')
            ->get();

        $globals = $all->whereNull('association_id')->values();
        $locals = $all->whereNotNull('association_id')->keyBy('code_statut');

        $statuts = collect();

        foreach ($globals as $global) {
            $local = $locals->get($global->code_statut);
            $effective = clone $global;
            $effective->id = $local ? $local->id : $global->id;
            $effective->source_id = $global->id;
            $effective->override_id = $local?->id;
            $effective->actif = $local ? (bool) $local->actif : (bool) $global->actif;
            $effective->description_statut = $local && $local->description_statut ? $local->description_statut : $global->description_statut;
            $effective->peut_modifier = false;
            $effective->peut_toggle = (bool) $global->actif || (bool) ($local && $local->actif);
            $effective->est_global = true;
            $effective->global_actif = (bool) $global->actif;
            $effective->personnalise = (bool) $local;
            $statuts->push($effective);
        }

        foreach ($locals as $code => $local) {
            $hasGlobal = $globals->firstWhere('code_statut', $code);
            if ($hasGlobal) {
                continue;
            }
            $local->peut_modifier = (int) $local->association_id === (int) $assocId;
            $local->peut_personnaliser = false;
            $local->peut_toggle = (int) $local->association_id === (int) $assocId;
            $local->est_global = false;
            $local->global_actif = true;
            $local->personnalise = true;
            $statuts->push($local);
        }

        return response()->json(['statuts' => $statuts->values()]);
    }

    public function storeStatutUser(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_statut_user');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'code_statut' => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        $modele = StatutUser::create([
            'association_id' => $assocId,
            'code_statut' => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
            'est_defaut' => false,
            'actif' => true,
        ]);

        $this->logAudit('creation_statut_utilisateur', 'StatutUser', $modele->id, null, [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ]);

        return back()->with('success', 'Nouveau statut utilisateur ajouté.');
    }

    public function updateStatutUser(Request $request, $statut)
    {
        $this->checkPermissionOrAdmin('modifier_statut_user');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = StatutUser::withoutGlobalScopes()->findOrFail($statut);

        $validated = $request->validate([
            'code_statut' => 'required|string|max:50',
            'description_statut' => 'required|string|max:255',
        ]);

        if ($modele->association_id === null) {
            $local = StatutUser::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_statut', $modele->code_statut)
                ->first();

            $payload = [
                'association_id' => $assocId,
                'code_statut' => $modele->code_statut,
                'description_statut' => $validated['description_statut'],
                'est_defaut' => false,
                'actif' => $local ? (bool) $local->actif : (bool) $modele->actif,
            ];

            if ($local) {
                $anciennes = $local->only(['code_statut', 'description_statut']);
                $local->update(['description_statut' => $validated['description_statut']]);
                $modele = $local;
            } else {
                $anciennes = ['code_statut' => $modele->code_statut, 'description_statut' => $modele->description_statut];
                $modele = StatutUser::create($payload);
            }

            $this->logAudit('personnalisation_statut_utilisateur', 'StatutUser', $modele->id, $anciennes, [
                'code_statut' => $modele->code_statut,
                'description_statut' => $modele->description_statut,
            ]);

            return back()->with('success', 'Statut utilisateur de base personnalisé pour votre association.');
        }

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403, 'Seuls les statuts personnalisés de votre association peuvent être modifiés.');
        }

        $anciennes = [
            'code_statut' => $modele->code_statut,
            'description_statut' => $modele->description_statut,
        ];

        $modele->update([
            'code_statut' => strtolower(trim($validated['code_statut'])),
            'description_statut' => $validated['description_statut'],
        ]);

        $this->logAudit(
            'modification_statut_utilisateur',
            'StatutUser',
            $modele->id,
            $anciennes,
            ['code_statut' => $modele->code_statut, 'description_statut' => $modele->description_statut]
        );

        return back()->with('success', 'Statut utilisateur mis à jour.');
    }

    public function toggleStatutUser($statut)
    {
        $this->checkPermissionOrAdmin('modifier_statut_user');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = StatutUser::withoutGlobalScopes()->findOrFail($statut);

        if ((int) $modele->association_id === (int) $assocId) {
            $global = StatutUser::withoutGlobalScopes()
                ->whereNull('association_id')
                ->where('code_statut', $modele->code_statut)
                ->first();
            if ($global && ! $global->actif && ! $modele->actif) {
                return back()->withErrors(['statut' => 'Ce statut de base a été désactivé par la plateforme et ne peut pas être activé.']);
            }
            $modele->update(['actif' => ! $modele->actif]);
        } elseif ($modele->association_id === null) {
            if (! $modele->actif) {
                return back()->withErrors(['statut' => 'Ce statut de base a été désactivé par la plateforme et ne peut pas être activé.']);
            }
            $local = StatutUser::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_statut', $modele->code_statut)
                ->first();

            if ($local) {
                $local->update(['actif' => ! $local->actif]);
                $modele = $local;
            } else {
                $modele = StatutUser::create([
                    'association_id' => $assocId,
                    'code_statut' => $modele->code_statut,
                    'description_statut' => $modele->description_statut,
                    'est_defaut' => false,
                    'actif' => false,
                ]);
            }
        } else {
            abort(403, 'Action non autorisée.');
        }

        $this->logAudit(
            $modele->actif ? 'activation_statut_utilisateur' : 'desactivation_statut_utilisateur',
            'StatutUser',
            $modele->id,
            null,
            ['code_statut' => $modele->code_statut, 'actif' => (bool) $modele->actif, 'association_id' => $assocId]
        );

        return back()->with('success', $modele->actif
            ? 'Statut utilisateur activé pour votre association.'
            : 'Statut utilisateur désactivé pour votre association. Il reste conservé mais n\'apparaît plus dans les formulaires.');
    }

    /**
     * Gérer les Types de Pièces d'Identité pour l'Association
     */
    public function typesPieces()
    {
        $this->checkPermissionOrAdmin(
            'voir_types_pieces',
            'creer_type_piece',
            'modifier_type_piece',
            'activer_type_piece',
            'desactiver_type_piece',
            'supprimer_type_piece'
        );
        $assocId = Auth::user()->effectiveAssociationId();

        $pieces = TypePieceIdentite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderByRaw('association_id IS NULL')
            ->orderBy('id', 'asc')
            ->get()
            ->unique('code_piece')
            ->values()
            ->map(function ($piece) use ($assocId) {
                $piece->peut_modifier = (int) $piece->association_id === (int) $assocId;

                return $piece;
            });

        return Inertia::render('Administration/TypesPieces/Index', [
            'pieces' => $pieces,
        ]);
    }

    public function storeTypePiece(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_type_piece');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'code_piece' => 'required|string|max:50',
            'nom_piece' => 'required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $codePiece = strtoupper(trim($validated['code_piece']));
        $existingLocal = TypePieceIdentite::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('code_piece', $codePiece)
            ->exists();

        if ($existingLocal) {
            throw ValidationException::withMessages([
                'code_piece' => 'Ce code de pièce existe déjà pour votre association.',
            ]);
        }

        $piece = TypePieceIdentite::create([
            'association_id' => $assocId,
            'code_piece' => $codePiece,
            'nom_piece' => $validated['nom_piece'],
            'description' => $validated['description'] ?? null,
            'statut' => true,
        ]);

        $this->logAudit('creation_type_piece', 'TypePieceIdentite', $piece->id, null, [
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
        ]);

        return back()->with('success', 'Nouveau type de pièce d\'identité ajouté.');
    }

    public function personnaliserTypePiece($id)
    {
        $this->checkPermissionOrAdmin('creer_type_piece', 'modifier_type_piece');
        $assocId = Auth::user()->effectiveAssociationId();
        $piece = TypePieceIdentite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->findOrFail($id);

        $exists = TypePieceIdentite::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('code_piece', $piece->code_piece)
            ->exists();

        if ($exists) {
            return back()->with('error', 'Ce type de pièce est déjà personnalisé pour votre association.');
        }

        $personnalisation = TypePieceIdentite::create([
            'association_id' => $assocId,
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
            'statut' => $piece->statut,
        ]);

        $this->logAudit('personnalisation_type_piece', 'TypePieceIdentite', $personnalisation->id, null, [
            'code_piece' => $personnalisation->code_piece,
            'nom_piece' => $personnalisation->nom_piece,
        ]);

        return back()->with('success', 'Une version personnalisée du type de pièce a été créée pour votre association.');
    }

    public function updateTypePiece(Request $request, $id)
    {
        $this->checkPermissionOrAdmin('modifier_type_piece');
        $assocId = Auth::user()->effectiveAssociationId();

        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        if ((int) $piece->association_id !== (int) $assocId) {
            abort(403, 'Seuls les types de pièces personnalisés de votre association peuvent être modifiés.');
        }

        $validated = $request->validate([
            'nom_piece' => 'sometimes|required|string|max:100',
            'description' => 'nullable|string|max:255',
        ]);

        $anciennes = [
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
        ];

        $piece->update($validated);

        $this->logAudit('modification_type_piece', 'TypePieceIdentite', $piece->id, $anciennes, [
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
        ]);

        return back()->with('success', 'Type de pièce mis à jour.');
    }

    public function toggleTypePiece($id)
    {
        $assocId = $this->requireAssociationId();
        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        if ((int) $piece->association_id === (int) $assocId) {
            $this->checkPermissionOrAdmin($piece->statut ? 'desactiver_type_piece' : 'activer_type_piece');
            $piece->update(['statut' => ! $piece->statut]);

            $this->logAudit(
                $piece->statut ? 'activation_type_piece' : 'desactivation_type_piece',
                'TypePieceIdentite',
                $piece->id,
                null,
                ['nom_piece' => $piece->nom_piece, 'statut' => (bool) $piece->statut]
            );

            return back()->with('success', $piece->statut
                ? 'Type de pièce activé.'
                : 'Type de pièce désactivé.');
        }

        if ($piece->association_id !== null) {
            abort(403, 'Vous ne pouvez pas modifier ce type de pièce.');
        }

        $this->checkPermissionOrAdmin($piece->statut ? 'desactiver_type_piece' : 'activer_type_piece');

        $local = TypePieceIdentite::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->where('code_piece', $piece->code_piece)
            ->first();

        $nouveauStatut = $local ? ! (bool) $local->statut : ! (bool) $piece->statut;

        $target = $local ?: TypePieceIdentite::withoutEvents(fn () => TypePieceIdentite::create([
            'association_id' => $assocId,
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
            'statut' => $nouveauStatut,
        ]));

        if ($local) {
            $local->update(['statut' => $nouveauStatut]);
        }

        $this->logAudit(
            $nouveauStatut ? 'activation_type_piece' : 'desactivation_type_piece',
            'TypePieceIdentite',
            $target->id,
            null,
            [
                'nom_piece' => $target->nom_piece,
                'statut' => (bool) $nouveauStatut,
                'source' => 'global_override',
                'code_piece' => $target->code_piece,
            ]
        );

        return back()->with('success', $nouveauStatut
            ? "Le type de pièce « {$target->nom_piece} » a été activé pour votre association."
            : "Le type de pièce « {$target->nom_piece} » a été désactivé pour votre association.");
    }

    public function destroyTypePiece($id)
    {
        $this->checkPermissionOrAdmin('supprimer_type_piece');
        $assocId = Auth::user()->effectiveAssociationId();
        $piece = TypePieceIdentite::withoutGlobalScopes()->findOrFail($id);

        if ((int) $piece->association_id !== (int) $assocId) {
            abort(403, 'Seuls les types de pièces personnalisés de votre association peuvent être supprimés.');
        }

        $donnees = [
            'code_piece' => $piece->code_piece,
            'nom_piece' => $piece->nom_piece,
            'description' => $piece->description,
            'statut' => (bool) $piece->statut,
        ];
        $pieceId = $piece->id;
        $piece->delete();

        $this->logAudit('suppression_type_piece', 'TypePieceIdentite', $pieceId, $donnees, null);

        return back()->with('success', 'Type de pièce supprimé.');
    }

    /**
     * Gérer les Périodicités
     */
    public function periodicites()
    {
        $this->checkPermissionOrAdmin('voir_periodicites');
        $assocId = Auth::user()->effectiveAssociationId();

        $all = Periodicite::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->orderBy('id')
            ->get();

        $globals = $all->whereNull('association_id')->values();
        $locals = $all->whereNotNull('association_id')->keyBy('code_periodicite');

        $periodicites = collect();

        foreach ($globals as $global) {
            $local = $locals->get($global->code_periodicite);
            $effective = clone $global;
            $effective->id = $local ? $local->id : $global->id;
            $effective->source_id = $global->id;
            $effective->override_id = $local?->id;
            $effective->actif = $global->actif ? ($local ? (bool) $local->actif : true) : false;
            $effective->description = $local && $local->description ? $local->description : $global->description;
            $effective->duree_jours = $local && $local->duree_jours ? $local->duree_jours : $global->duree_jours;
            $effective->duree_mois = $local ? $local->duree_mois : $global->duree_mois;
            $effective->peut_modifier = false;
            $effective->peut_personnaliser = (bool) $global->actif;
            $effective->peut_toggle = (bool) $global->actif;
            $effective->est_global = true;
            $effective->global_actif = (bool) $global->actif;
            $effective->personnalise = (bool) $local;
            $periodicites->push($effective);
        }

        foreach ($locals as $code => $local) {
            $hasGlobal = $globals->firstWhere('code_periodicite', $code);
            if ($hasGlobal) {
                continue;
            }
            $local->peut_modifier = (int) $local->association_id === (int) $assocId;
            $local->peut_personnaliser = false;
            $local->peut_toggle = (int) $local->association_id === (int) $assocId;
            $local->est_global = false;
            $local->global_actif = true;
            $local->personnalise = true;
            $periodicites->push($local);
        }

        return Inertia::render('Administration/Periodicites/Index', [
            'periodicites' => $periodicites->values(),
        ]);
    }

    public function storePeriodicite(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_periodicite');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'code_periodicite' => 'required|string|max:50',
            'description' => 'required|string|max:255',
            'duree_jours' => 'required|integer|min:1',
            'duree_mois' => 'nullable|integer|min:0',
        ]);

        $modele = Periodicite::create([
            'association_id' => $assocId,
            'code_periodicite' => strtolower(trim($validated['code_periodicite'])),
            'description' => $validated['description'],
            'duree_jours' => $validated['duree_jours'],
            'duree_mois' => $validated['duree_mois'] ?? 0,
            'est_defaut' => false,
            'actif' => true,
        ]);

        $this->logAudit('creation_periodicite', 'Periodicite', $modele->id, null, [
            'code_periodicite' => $modele->code_periodicite,
            'description' => $modele->description,
            'duree_jours' => $modele->duree_jours,
            'duree_mois' => $modele->duree_mois,
        ]);

        return back()->with('success', 'Périodicité créée avec succès.');
    }

    public function updatePeriodicite(Request $request, $periodicite)
    {
        $this->checkPermissionOrAdmin('modifier_periodicite');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = Periodicite::withoutGlobalScopes()->findOrFail($periodicite);

        $validated = $request->validate([
            'code_periodicite' => 'required|string|max:50',
            'description' => 'required|string|max:255',
            'duree_jours' => 'required|integer|min:1',
            'duree_mois' => 'nullable|integer|min:0',
        ]);

        if ($modele->association_id === null) {
            $local = Periodicite::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_periodicite', $modele->code_periodicite)
                ->first();

            $payload = [
                'association_id' => $assocId,
                'code_periodicite' => $modele->code_periodicite,
                'description' => $validated['description'],
                'duree_jours' => $validated['duree_jours'],
                'duree_mois' => $validated['duree_mois'] ?? 0,
                'est_defaut' => false,
                'actif' => $local ? (bool) $local->actif : (bool) $modele->actif,
            ];

            if ($local) {
                $anciennes = $local->only(['code_periodicite', 'description', 'duree_jours', 'duree_mois']);
                $local->update([
                    'description' => $validated['description'],
                    'duree_jours' => $validated['duree_jours'],
                    'duree_mois' => $validated['duree_mois'] ?? 0,
                ]);
                $modele = $local;
            } else {
                $anciennes = $modele->only(['code_periodicite', 'description', 'duree_jours', 'duree_mois']);
                $modele = Periodicite::create($payload);
            }

            $this->logAudit('personnalisation_periodicite', 'Periodicite', $modele->id, $anciennes, [
                'code_periodicite' => $modele->code_periodicite,
                'description' => $modele->description,
            ]);

            return back()->with('success', 'Périodicité de base personnalisée pour votre association.');
        }

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403, 'Seules les périodicités personnalisées de votre association peuvent être modifiées.');
        }

        $anciennes = [
            'code_periodicite' => $modele->code_periodicite,
            'description' => $modele->description,
            'duree_jours' => $modele->duree_jours,
            'duree_mois' => $modele->duree_mois,
        ];

        $modele->update([
            'code_periodicite' => strtolower(trim($validated['code_periodicite'])),
            'description' => $validated['description'],
            'duree_jours' => $validated['duree_jours'],
            'duree_mois' => $validated['duree_mois'] ?? 0,
        ]);

        $this->logAudit('modification_periodicite', 'Periodicite', $modele->id, $anciennes, [
            'code_periodicite' => $modele->code_periodicite,
            'description' => $modele->description,
            'duree_jours' => $modele->duree_jours,
            'duree_mois' => $modele->duree_mois,
        ]);

        return back()->with('success', 'Périodicité mise à jour.');
    }

    public function togglePeriodicite($periodicite)
    {
        $this->checkPermissionOrAdmin('modifier_periodicite');
        $assocId = Auth::user()->effectiveAssociationId();

        $modele = Periodicite::withoutGlobalScopes()->findOrFail($periodicite);

        if ((int) $modele->association_id === (int) $assocId) {
            $global = Periodicite::withoutGlobalScopes()
                ->whereNull('association_id')
                ->where('code_periodicite', $modele->code_periodicite)
                ->first();
            if ($global && ! $global->actif && ! $modele->actif) {
                return back()->withErrors(['periodicite' => 'Cette périodicité de base a été désactivée par la plateforme et ne peut pas être activée.']);
            }
            $modele->update(['actif' => ! $modele->actif]);
        } elseif ($modele->association_id === null) {
            if (! $modele->actif) {
                return back()->withErrors(['periodicite' => 'Cette périodicité de base a été désactivée par la plateforme et ne peut pas être activée.']);
            }
            $local = Periodicite::withoutGlobalScopes()
                ->where('association_id', $assocId)
                ->where('code_periodicite', $modele->code_periodicite)
                ->first();

            if ($local) {
                $local->update(['actif' => ! $local->actif]);
                $modele = $local;
            } else {
                $modele = Periodicite::create([
                    'association_id' => $assocId,
                    'code_periodicite' => $modele->code_periodicite,
                    'description' => $modele->description,
                    'duree_jours' => $modele->duree_jours,
                    'duree_mois' => $modele->duree_mois ?? 0,
                    'est_defaut' => false,
                    'actif' => false,
                ]);
            }
        } else {
            abort(403, 'Action non autorisée.');
        }

        $this->logAudit(
            $modele->actif ? 'activation_periodicite' : 'desactivation_periodicite',
            'Periodicite',
            $modele->id,
            null,
            ['code_periodicite' => $modele->code_periodicite, 'actif' => (bool) $modele->actif, 'association_id' => $assocId]
        );

        return back()->with('success', $modele->actif
            ? 'Périodicité activée pour votre association.'
            : 'Périodicité désactivée pour votre association. Elle reste conservée mais n\'apparaît plus dans les formulaires.');
    }

    /**
     * Gérer les Devises
     */
    public function devises()
    {
        $this->checkPermissionOrAdmin('voir_devises');
        $assocId = Auth::user()->effectiveAssociationId();

        $deviseActive = Devise::activePourAssociation($assocId);

        // Lot 1 multi-devises : plusieurs devises peuvent être actives pour
        // l'association ; une seule sert de devise par défaut.
        $pivots = AssociationDevise::where('association_id', $assocId)
            ->get()
            ->keyBy('devise_id');

        $devises = Devise::whereNull('association_id')
            ->orderBy('code_devise')
            ->get()
            ->map(function ($d) use ($deviseActive, $pivots) {
                $pivot = $pivots->get($d->id);
                $estActive = $pivot ? (bool) $pivot->est_actif : true;
                $estDefaut = $deviseActive && (int) $deviseActive->id === (int) $d->id && $d->statut === 'actif';

                return [
                    'id' => $d->id,
                    'code_devise' => $d->code_devise,
                    'nom_devise' => $d->nom_devise,
                    'symbole' => $d->symbole ?: $d->code_devise,
                    'supporte_cinetpay' => (bool) $d->supporte_cinetpay,
                    'statut_global' => $d->statut,
                    'est_actif' => $estActive,
                    'est_defaut' => $estDefaut,
                ];
            });

        return Inertia::render('Administration/Devises/Index', [
            'devises' => $devises,
            'deviseActiveId' => $deviseActive?->id,
        ]);
    }

    public function storeDevise(Request $request)
    {
        abort(403, 'La création de devises est réservée au Super Administrateur.');
    }

    public function toggleDevise(Request $request, Devise $devise)
    {
        $this->checkPermissionOrAdmin('modifier_devise');
        $assocId = Auth::user()->effectiveAssociationId();

        if ($devise->association_id !== null) {
            abort(403);
        }

        if ($devise->statut !== 'actif') {
            return back()->with('error', 'Cette devise est désactivée au niveau de la plateforme.');
        }

        $pivot = AssociationDevise::firstOrNew([
            'association_id' => $assocId,
            'devise_id' => $devise->id,
        ]);

        $estActiveActuellement = $pivot->exists ? (bool) $pivot->est_actif : true;

        if ($pivot->exists && $pivot->est_defaut && $estActiveActuellement) {
            return back()->with('error', "{$devise->code_devise} est la devise par défaut : choisissez d'abord une autre devise par défaut avant de la désactiver.");
        }

        if ($estActiveActuellement) {
            $globalesActives = Devise::whereNull('association_id')->where('statut', 'actif')->count();
            $desactivees = AssociationDevise::where('association_id', $assocId)
                ->where('est_actif', false)
                ->count();

            if (($globalesActives - $desactivees) <= 1) {
                return back()->with('error', "Au moins une devise doit rester active pour l'association.");
            }
        }

        $pivot->est_actif = ! $estActiveActuellement;

        if (! $pivot->est_actif) {
            $pivot->est_defaut = false;
        }

        $pivot->save();

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => $pivot->est_actif ? 'activation_devise' : 'desactivation_devise',
            'model_type' => 'Devise',
            'model_id' => $devise->id,
            'anciennes_valeurs' => ['est_actif' => $estActiveActuellement],
            'nouvelles_valeurs' => ['est_actif' => (bool) $pivot->est_actif],
            'ip_address' => $request->ip(),
        ]);

        return back()->with(
            'success',
            $pivot->est_actif
                ? "{$devise->code_devise} est maintenant disponible pour les cycles."
                : "{$devise->code_devise} a été désactivée pour l'association."
        );
    }

    public function setDefautDevise(Request $request, Devise $devise)
    {
        $this->checkPermissionOrAdmin('modifier_devise');
        $assocId = Auth::user()->effectiveAssociationId();

        if ($devise->association_id !== null || $devise->statut !== 'actif') {
            return back()->with('error', 'Cette devise n\'est pas disponible.');
        }

        $ancienne = Devise::activePourAssociation($assocId);

        AssociationDevise::where('association_id', $assocId)->update(['est_defaut' => false]);

        AssociationDevise::updateOrCreate(
            ['association_id' => $assocId, 'devise_id' => $devise->id],
            ['est_actif' => true, 'est_defaut' => true]
        );

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'changement_devise',
            'model_type' => 'Devise',
            'model_id' => $devise->id,
            'anciennes_valeurs' => $ancienne ? ['devise_id' => $ancienne->id, 'code_devise' => $ancienne->code_devise] : null,
            'nouvelles_valeurs' => ['devise_id' => $devise->id, 'code_devise' => $devise->code_devise, 'est_defaut' => true],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Devise par défaut de l'association : {$devise->code_devise}. Les nouveaux cycles seront pré-sélectionnés dans cette devise.");
    }

    /**
     * Résout la devise d'un modèle de caution : elle doit être active pour
     * l'association, sinon on retombe sur la devise par défaut.
     */
    private function resoudreDeviseAssociation(int $assocId, $deviseId): ?Devise
    {
        $devises = Devise::actifsPourAssociation($assocId);

        if ($deviseId !== null && $deviseId !== '') {
            $devise = $devises->firstWhere('id', (int) $deviseId);

            if (! $devise) {
                throw ValidationException::withMessages([
                    'devise_id' => "La devise sélectionnée n'est pas active pour votre association.",
                ]);
            }

            return $devise;
        }

        return Devise::defautPourAssociation($assocId);
    }

    /**
     * Modèles de cautions réutilisables (Lot 12b).
     */
    public function modelesCautions()
    {
        $this->checkPermissionOrAdmin('voir_cautions');
        $assocId = Auth::user()->effectiveAssociationId();

        $deviseActive = Devise::activePourAssociation($assocId);

        $modeles = ModeleCaution::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->with('devise')
            ->orderByDesc('est_actif')
            ->orderBy('nom')
            ->get()
            ->map(fn (ModeleCaution $m) => [
                'id' => $m->id,
                'nom' => $m->nom,
                'montant' => (float) $m->montant,
                'description' => $m->description,
                'est_actif' => (bool) $m->est_actif,
                'devise_id' => $m->devise_id,
                'devise_code' => $m->devise?->code_devise ?: ($deviseActive?->code_devise),
                'devise_symbole' => $m->devise?->symbole
                    ?: ($m->devise?->code_devise ?: ($deviseActive?->symbole ?: $deviseActive?->code_devise)),
            ]);

        $devisesDisponibles = Devise::actifsPourAssociation($assocId)
            ->map(fn (Devise $d) => [
                'id' => $d->id,
                'code' => $d->code_devise,
                'nom' => $d->nom_devise,
                'symbole' => $d->symbole ?: $d->code_devise,
            ])
            ->values();

        return Inertia::render('Administration/ModelesCautions/Index', [
            'modeles' => $modeles,
            'devisesDisponibles' => $devisesDisponibles,
            'deviseActive' => $deviseActive ? [
                'id' => $deviseActive->id,
                'code' => $deviseActive->code_devise,
                'symbole' => $deviseActive->symbole ?: $deviseActive->code_devise,
            ] : null,
        ]);
    }

    public function storeModeleCaution(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_caution');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'nom' => 'required|string|max:120',
            'montant' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:500',
            'devise_id' => 'nullable|integer|exists:devises,id',
        ]);

        $devise = $this->resoudreDeviseAssociation($assocId, $validated['devise_id'] ?? null);

        $modele = ModeleCaution::create([
            'association_id' => $assocId,
            'devise_id' => $devise?->id,
            'nom' => $validated['nom'],
            'montant' => $validated['montant'],
            'description' => $validated['description'] ?? null,
            'est_actif' => true,
        ]);

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'creation_caution',
            'model_type' => 'ModeleCaution',
            'model_id' => $modele->id,
            'nouvelles_valeurs' => $modele->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Modèle de caution créé avec succès.');
    }

    public function updateModeleCaution(Request $request, ModeleCaution $modele)
    {
        $this->checkPermissionOrAdmin('modifier_caution');
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'nom' => 'required|string|max:120',
            'montant' => 'required|numeric|min:0',
            'description' => 'nullable|string|max:500',
            'devise_id' => 'nullable|integer|exists:devises,id',
        ]);

        $devise = $this->resoudreDeviseAssociation($assocId, $validated['devise_id'] ?? $modele->devise_id);

        $anciennes = $modele->toArray();
        $modele->update([
            'nom' => $validated['nom'],
            'montant' => $validated['montant'],
            'description' => $validated['description'] ?? null,
            'devise_id' => $devise?->id,
        ]);

        AuditLog::create([
            'association_id' => $assocId,
            'user_id' => Auth::id(),
            'action' => 'modification_caution',
            'model_type' => 'ModeleCaution',
            'model_id' => $modele->id,
            'anciennes_valeurs' => $anciennes,
            'nouvelles_valeurs' => $modele->toArray(),
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Modèle de caution mis à jour.');
    }

    public function toggleModeleCaution(ModeleCaution $modele)
    {
        $this->checkPermissionOrAdmin('modifier_caution');
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $modele->association_id !== (int) $assocId) {
            abort(403);
        }

        $modele->update(['est_actif' => ! $modele->est_actif]);

        $this->logAudit(
            $modele->est_actif ? 'activation_caution' : 'desactivation_caution',
            'ModeleCaution',
            $modele->id,
            null,
            ['nom' => $modele->nom, 'est_actif' => (bool) $modele->est_actif]
        );

        return back()->with('success', 'Statut du modèle de caution mis à jour.');
    }

    /**
     * Règles de pénalités
     */
    public function penalitesRegles()
    {
        $this->checkPermissionOrAdmin(
            'voir_regles_penalites',
            'regle_penalite.gerer',
            'creer_regle_penalite',
            'modifier_regle_penalite',
            'activer_regle_penalite',
            'desactiver_regle_penalite'
        );
        $assocId = Auth::user()->effectiveAssociationId();

        $regles = ReglePenalite::withoutGlobalScopes()
            ->where('association_id', $assocId)
            ->with(['actionParametre', 'conditionParametre', 'modeParametre'])
            ->orderByDesc('actif')
            ->orderBy('nom')
            ->get();

        $parametres = ParametrePenalite::visiblesPour($assocId)
            ->actif()
            ->orderBy('nom')
            ->get();

        return Inertia::render('Administration/PenalitesRegles/Index', [
            'regles' => $regles,
            'actions' => $parametres->where('categorie', 'action')->values(),
            'conditions' => $parametres->where('categorie', 'condition')->values(),
            'modes' => $parametres->where('categorie', 'mode')->values(),
        ]);
    }

    public function storePenaliteRegle(Request $request)
    {
        $this->checkPermissionOrAdmin('creer_regle_penalite');
        $assocId = Auth::user()->effectiveAssociationId();

        $validated = $this->validatePenaliteRegle($request, $assocId);

        $regle = ReglePenalite::create([
            'association_id' => $assocId,
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'action_parametre_id' => $validated['action_parametre_id'],
            'condition_parametre_id' => $validated['condition_parametre_id'],
            'mode_parametre_id' => $validated['mode_parametre_id'],
            'seuil' => $validated['seuil'] ?? null,
            'valeur' => $validated['valeur'] ?? 0,
            'actif' => $validated['actif'] ?? true,
        ]);

        $this->logAudit('creation_regle_penalite', 'ReglePenalite', $regle->id, null, [
            'nom' => $regle->nom,
            'seuil' => $regle->seuil,
            'valeur' => $regle->valeur,
        ]);

        return back()->with('success', 'Règle de pénalité configurée.');
    }

    public function updatePenaliteRegle(Request $request, ReglePenalite $regle)
    {
        $this->checkPermissionOrAdmin('modifier_regle_penalite');
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $regle->association_id !== (int) $assocId) {
            abort(403);
        }

        $validated = $this->validatePenaliteRegle($request, $assocId);

        $anciennes = [
            'nom' => $regle->nom,
            'seuil' => $regle->seuil,
            'valeur' => $regle->valeur,
            'actif' => (bool) $regle->actif,
        ];

        $regle->update([
            'nom' => $validated['nom'],
            'description' => $validated['description'] ?? null,
            'action_parametre_id' => $validated['action_parametre_id'],
            'condition_parametre_id' => $validated['condition_parametre_id'],
            'mode_parametre_id' => $validated['mode_parametre_id'],
            'seuil' => $validated['seuil'] ?? null,
            'valeur' => $validated['valeur'] ?? 0,
        ]);

        $this->logAudit('modification_regle_penalite', 'ReglePenalite', $regle->id, $anciennes, [
            'nom' => $regle->nom,
            'seuil' => $regle->seuil,
            'valeur' => $regle->valeur,
            'actif' => (bool) $regle->actif,
        ]);

        return back()->with('success', 'Règle de pénalité mise à jour.');
    }

    public function togglePenaliteRegle(ReglePenalite $regle)
    {
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $regle->association_id !== (int) $assocId) {
            abort(403);
        }

        $this->checkPermissionOrAdmin($regle->actif ? 'desactiver_regle_penalite' : 'activer_regle_penalite');
        $regle->update(['actif' => ! $regle->actif]);

        $this->logAudit(
            $regle->actif ? 'activation_regle_penalite' : 'desactivation_regle_penalite',
            'ReglePenalite',
            $regle->id,
            null,
            ['nom' => $regle->nom, 'actif' => (bool) $regle->actif]
        );

        return back()->with('success', $regle->actif
            ? 'Règle activée.'
            : 'Règle désactivée.');
    }

    private function validatePenaliteRegle(Request $request, int $assocId): array
    {
        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'description' => 'nullable|string',
            'action_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'condition_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'mode_parametre_id' => 'required|integer|exists:parametres_penalites,id',
            'seuil' => 'nullable|integer|min:0',
            'valeur' => 'nullable|numeric|min:0',
        ]);

        $this->assertParametreCategorie($assocId, (int) $validated['action_parametre_id'], 'action', 'action_parametre_id');
        $this->assertParametreCategorie($assocId, (int) $validated['condition_parametre_id'], 'condition', 'condition_parametre_id');
        $this->assertParametreCategorie($assocId, (int) $validated['mode_parametre_id'], 'mode', 'mode_parametre_id');

        return $validated;
    }

    private function assertParametreCategorie(int $assocId, int $parametreId, string $categorie, string $field): void
    {
        $valide = ParametrePenalite::where('id', $parametreId)
            ->where('categorie', $categorie)
            ->where(function ($query) use ($assocId) {
                $query->whereNull('association_id')
                    ->orWhere('association_id', $assocId);
            })
            ->exists();

        if (! $valide) {
            throw ValidationException::withMessages([
                $field => "Le paramètre sélectionné n'est pas valide pour la catégorie {$categorie}.",
            ]);
        }
    }

    /**
     * Charte et Organigramme : page de consultation + formulaires séparés.
     */
    public function charte()
    {
        $this->checkPermissionOrAdmin('voir_charte', 'gerer_charte', 'telecharger_documents_charte');
        $user = Auth::user();
        $assocId = (int) $user->effectiveAssociationId();

        $charte = Charte::where('association_id', $assocId)->first();
        $association = Association::find($assocId);

        $canEdit = method_exists($user, 'hasPermission') && $user->hasPermission('gerer_charte');

        return Inertia::render('Administration/Charte/Index', [
            'charte' => $charte,
            'association' => $association,
            'canEdit' => $canEdit,
            'canDownloadDocuments' => method_exists($user, 'hasPermission')
                && $user->hasPermission('telecharger_documents_charte'),
            'utilisationAutomatiqueCaution' => (bool) ($association->utilisation_automatique_caution ?? false),
        ]);
    }

    public function downloadCharteDocument(string $document)
    {
        $this->checkPermissionOrAdmin('telecharger_documents_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();
        $charte = Charte::where('association_id', $assocId)->firstOrFail();

        [$storedPath, $downloadName] = match ($document) {
            'charte' => [$charte->doc_charte, 'charte-association.pdf'],
            'organigramme' => [$charte->doc_organigramme, 'organigramme-association.pdf'],
            default => abort(404, 'Document introuvable.'),
        };

        if (! $storedPath) {
            abort(404, 'Document introuvable.');
        }

        if (str_starts_with($storedPath, 'http://') || str_starts_with($storedPath, 'https://')) {
            $urlPath = parse_url($storedPath, PHP_URL_PATH);
            if (! is_string($urlPath) || ! str_starts_with($urlPath, '/storage/')) {
                abort(404, 'Document introuvable.');
            }
            $storedPath = substr($urlPath, strlen('/storage/'));
        } elseif (str_starts_with($storedPath, '/storage/')) {
            $storedPath = substr($storedPath, strlen('/storage/'));
        } else {
            $storedPath = ltrim($storedPath, '/');
        }

        if (str_contains($storedPath, '..') || ! Storage::disk('public')->exists($storedPath)) {
            abort(404, 'Document introuvable.');
        }

        return Storage::disk('public')->download($storedPath, $downloadName);
    }

    private function associationCourante(): Association
    {
        return Association::findOrFail((int) Auth::user()->effectiveAssociationId());
    }

    private function charteCourante(int $assocId): Charte
    {
        return Charte::firstOrNew(['association_id' => $assocId]);
    }

    /**
     * Bloc 1 : identité et coordonnées de l'association.
     */
    public function updateCharteIdentite(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'nom' => 'required|string|max:255',
            'numero_depot' => 'nullable|string|max:100',
            'adresse' => 'nullable|string|max:255',
            'telephone' => 'nullable|string|max:30',
            'email' => 'nullable|email|max:255',
        ]);

        $association = $this->associationCourante();
        $association->update($validated);

        $this->logAudit('modification_charte_identite', 'Association', $assocId, null, $validated);

        return back()->with('success', "Identité et coordonnées de l'association enregistrées.");
    }

    /**
     * Bloc 2 : logo de l'association.
     */
    public function updateCharteLogo(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $request->validate([
            'logo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ], [
            'logo.required' => 'Choisissez une image pour le logo.',
        ]);

        $association = $this->associationCourante();
        $ancienLogo = $association->logo;
        $nouveauLogo = $request->file('logo')->store('logos/'.$assocId, 'public');

        $association->update(['logo' => $nouveauLogo]);

        if ($ancienLogo && $ancienLogo !== $nouveauLogo) {
            Storage::disk('public')->delete($ancienLogo);
        }

        $this->logAudit(
            'modification_charte_logo',
            'Association',
            $assocId,
            ['logo' => $ancienLogo],
            ['logo' => $nouveauLogo]
        );

        return back()->with('success', "Logo de l'association enregistré.");
    }

    /**
     * Suppression du logo de l'association.
     */
    public function deleteCharteLogo()
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $association = $this->associationCourante();
        $ancienLogo = $association->logo;

        if ($ancienLogo) {
            Storage::disk('public')->delete($ancienLogo);
            $association->update(['logo' => null]);

            $this->logAudit(
                'suppression_charte_logo',
                'Association',
                $assocId,
                ['logo' => $ancienLogo],
                ['logo' => null]
            );
        }

        return back()->with('success', "Logo de l'association supprimé.");
    }

    /**
     * Bloc 3 : charte (fichier PDF + texte).
     */
    public function updateCharteDocument(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'doc_charte' => 'nullable|file|mimes:pdf|max:10240',
            'contenu' => 'nullable|string',
        ]);

        $charte = $this->charteCourante($assocId);
        $ancienDoc = $charte->doc_charte;

        if ($request->hasFile('doc_charte')) {
            $charte->doc_charte = $request->file('doc_charte')->store('chartes/'.$assocId, 'public');

            if ($ancienDoc && $ancienDoc !== $charte->doc_charte) {
                Storage::disk('public')->delete($ancienDoc);
            }
        }

        if (array_key_exists('contenu', $validated)) {
            $charte->contenu = $validated['contenu'];
        }

        $charte->save();

        $this->logAudit(
            'modification_charte_document',
            'Charte',
            $charte->id,
            ['doc_charte' => $ancienDoc],
            ['doc_charte' => $charte->doc_charte, 'contenu' => $charte->contenu]
        );

        return back()->with('success', 'Charte enregistrée avec succès.');
    }

    /**
     * Bloc 4 : organigramme (fichier PDF + texte).
     */
    public function updateCharteOrganigramme(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'doc_organigramme' => 'nullable|file|mimes:pdf|max:10240',
            'contenu_organigramme' => 'nullable|string',
        ]);

        $charte = $this->charteCourante($assocId);
        $ancienDoc = $charte->doc_organigramme;

        if ($request->hasFile('doc_organigramme')) {
            $charte->doc_organigramme = $request->file('doc_organigramme')->store('organigrammes/'.$assocId, 'public');

            if ($ancienDoc && $ancienDoc !== $charte->doc_organigramme) {
                Storage::disk('public')->delete($ancienDoc);
            }
        }

        if (array_key_exists('contenu_organigramme', $validated)) {
            $charte->contenu_organigramme = $validated['contenu_organigramme'];
        }

        $charte->save();

        $this->logAudit(
            'modification_charte_organigramme',
            'Charte',
            $charte->id,
            ['doc_organigramme' => $ancienDoc],
            ['doc_organigramme' => $charte->doc_organigramme, 'contenu_organigramme' => $charte->contenu_organigramme]
        );

        return back()->with('success', 'Organigramme enregistré avec succès.');
    }

    /**
     * Bloc 5 : informations administratives complémentaires.
     */
    public function updateCharteInformations(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'informations_admin' => 'nullable|string',
        ]);

        $association = $this->associationCourante();
        $association->update([
            'informations_admin' => $validated['informations_admin'] ?? null,
        ]);

        $this->logAudit(
            'modification_charte_informations',
            'Association',
            $assocId,
            null,
            ['informations_admin' => $association->informations_admin]
        );

        return back()->with('success', 'Informations administratives enregistrées.');
    }

    /**
     * Active ou désactive l'utilisation automatique de la caution pour les impayés.
     */
    public function updateCautionAutomatique(Request $request)
    {
        $this->checkPermissionOrAdmin('gerer_charte');
        $assocId = (int) Auth::user()->effectiveAssociationId();

        $validated = $request->validate([
            'utilisation_automatique_caution' => 'required|boolean',
        ]);

        $association = $this->associationCourante();
        $ancienne = (bool) $association->utilisation_automatique_caution;
        $association->update([
            'utilisation_automatique_caution' => (bool) $validated['utilisation_automatique_caution'],
        ]);

        $this->logAudit(
            'modification_parametre_caution_automatique',
            'Association',
            $assocId,
            ['utilisation_automatique_caution' => $ancienne],
            ['utilisation_automatique_caution' => (bool) $association->utilisation_automatique_caution]
        );

        return back()->with('success', $association->utilisation_automatique_caution
            ? 'Utilisation automatique de la caution activée.'
            : 'Utilisation automatique de la caution désactivée.');
    }

    /**
     * Journal des modifications de l'association connectée.
     *
     * L'association est toujours imposée côté serveur : aucun paramètre de
     * requête ne permet de consulter les journaux d'une autre association.
     */
    public function auditLogs(Request $request)
    {
        $this->checkPermissionOrAdmin('voir_journal_audit');

        $assocId = (int) (Auth::user()?->effectiveAssociationId() ?? 0);
        if ($assocId <= 0) {
            abort(403, "Aucune association n'est associée à votre compte.");
        }

        $perPage = (int) $request->input('per_page', 10);
        if (! in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $search = trim((string) $request->input('search', ''));
        $userId = $request->input('user_id');
        $action = $request->input('action');
        $module = $request->input('model_type');
        $dateDebut = $request->input('date_debut');
        $dateFin = $request->input('date_fin');

        $sort = (string) $request->input('sort', 'created_at');
        if (! in_array($sort, ['created_at', 'action', 'model_type', 'ip_address', 'id'], true)) {
            $sort = 'created_at';
        }
        $direction = strtolower((string) $request->input('direction', 'desc')) === 'asc' ? 'asc' : 'desc';

        // Cloisonnement strict : uniquement les journaux de l'association connectée.
        $query = AuditLog::with(['user'])
            ->where('association_id', $assocId);

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                    ->orWhere('model_type', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhereHas('user', function ($u) use ($search) {
                        $u->where('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        if (! empty($userId)) {
            $query->where('user_id', $userId);
        }

        if (! empty($action)) {
            $query->where('action', $action);
        }

        if (! empty($module)) {
            $query->where('model_type', $module);
        }

        if (! empty($dateDebut)) {
            $query->whereDate('created_at', '>=', $dateDebut);
        }

        if (! empty($dateFin)) {
            $query->whereDate('created_at', '<=', $dateFin);
        }

        $logs = $query
            ->orderBy($sort, $direction)
            ->orderBy('id', 'desc')
            ->paginate($perPage)
            ->withQueryString();

        // Ajoute un libellé lisible de la cible (membre, utilisateur, rôle...).
        $logs->getCollection()->transform(function (AuditLog $log) use ($assocId) {
            $log->setAttribute('cible_libelle', $this->resolveAuditTarget($log, $assocId));

            return $log;
        });

        return Inertia::render('Administration/AuditLogs/Index', [
            'logs' => $logs,
            'users' => Users::where('association_id', $assocId)
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'actions' => AuditLog::where('association_id', $assocId)
                ->select('action')->distinct()->orderBy('action')->pluck('action')->filter()->values(),
            'modules' => AuditLog::where('association_id', $assocId)
                ->select('model_type')->whereNotNull('model_type')->distinct()->orderBy('model_type')->pluck('model_type')->filter()->values(),
            'filters' => [
                'search' => $search,
                'user_id' => $userId,
                'action' => $action,
                'model_type' => $module,
                'date_debut' => $dateDebut,
                'date_fin' => $dateFin,
                'sort' => $sort,
                'direction' => $direction,
                'per_page' => $perPage,
            ],
        ]);
    }

    /**
     * Retrouve le libellé lisible de la cible d'un journal, sans jamais
     * sortir du périmètre de l'association concernée.
     */
    private function resolveAuditTarget(AuditLog $log, int $assocId): ?string
    {
        $id = (int) ($log->model_id ?? 0);
        if ($id <= 0) {
            return null;
        }

        $modelType = strtolower((string) $log->model_type);

        try {
            switch ($modelType) {
                case 'member':
                case 'members':
                    $row = DB::table('members')
                        ->where('id', $id)
                        ->where('association_id', $assocId)
                        ->first();

                    return $row ? trim(($row->prenom ?? '').' '.($row->nom ?? '')) : null;

                case 'user':
                case 'users':
                    return DB::table('users')
                        ->where('id', $id)
                        ->where('association_id', $assocId)
                        ->value('name');

                case 'role':
                case 'roles':
                    return DB::table('roles')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->value('nom');

                case 'statutmembre':
                case 'statut_membre':
                    $row = DB::table('statuts_membres')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->first();

                    return $row ? ($row->description_statut ?: $row->code_statut) : null;

                case 'statutuser':
                case 'statut_user':
                    $row = DB::table('statuts_users')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->first();

                    return $row ? ($row->description_statut ?: $row->code_statut) : null;

                case 'typepieceidentite':
                    $row = DB::table('types_pieces_identite')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->first();

                    return $row ? ($row->nom_piece ?: $row->code_piece) : null;

                case 'periodicite':
                    return DB::table('periodicites')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->value('description');

                case 'moyenpaiement':
                    return DB::table('moyens_paiement')
                        ->where('id', $id)
                        ->where(function ($q) use ($assocId) {
                            $q->where('association_id', $assocId)->orWhereNull('association_id');
                        })
                        ->value('nom_paiement');

                case 'modelecaution':
                    return DB::table('modeles_cautions')
                        ->where('id', $id)
                        ->where('association_id', $assocId)
                        ->value('nom');

                case 'devise':
                    return DB::table('devises')->where('id', $id)->value('nom_devise');

                case 'association':
                    // Uniquement sa propre association : jamais le nom d'une autre.
                    return $id === $assocId
                        ? DB::table('associations')->where('id', $id)->value('nom')
                        : null;
            }
        } catch (\Throwable $e) {
            return null;
        }

        return null;
    }

    /**
     * Permissions individuelles par utilisateur (accorder / révoquer)
     */
    public function userPermissions(Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $user->association_id !== (int) $assocId) {
            abort(403);
        }

        // withoutGlobalScopes() + dé-duplication par nom : toutes les permissions
        // (globales et propres à l'association) doivent apparaître dans les groupes.
        $allPermissions = Permission::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->where('association_id', $assocId)->orWhereNull('association_id');
            })
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->orderByDesc('association_id')
            ->get()
            ->unique('nom')
            ->values();

        $permissionsByNom = $allPermissions->keyBy('nom');

        $rawOverrides = UserPermission::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->get();
        $overridePermIds = $rawOverrides->pluck('permission_id')->unique()->all();
        $overridePermModels = ! empty($overridePermIds)
            ? Permission::withoutGlobalScopes()->whereIn('id', $overridePermIds)->get()->keyBy('id')
            : collect();

        $userPerms = collect();
        foreach ($rawOverrides as $override) {
            $permModel = $overridePermModels->get($override->permission_id);
            $targetPerm = $permModel ? $permissionsByNom->get($permModel->nom) : null;
            $targetPermId = $targetPerm ? (int) $targetPerm->id : (int) $override->permission_id;

            $existing = $userPerms->get($targetPermId);
            if (! $existing || $override->locked_by_superadmin || (int) $override->permission_id === $targetPermId) {
                $userPerms->put($targetPermId, [
                    'autorise' => (bool) $override->autorise,
                    'locked_by_superadmin' => (bool) $override->locked_by_superadmin,
                ]);
            }
        }

        $effectiveRole = $user->effectiveRole() ?? $user->roleModel()->withoutGlobalScopes()->first();
        $rolePermissionNames = [];
        if ($effectiveRole) {
            if ($effectiveRole->association_id === null && $assocId !== null) {
                $roleSettings = DB::table('association_role_settings')
                    ->where('association_id', $assocId)
                    ->where('role_id', $effectiveRole->id)
                    ->first();

                if ($roleSettings && $roleSettings->permissions_customized) {
                    $customPermIds = DB::table('association_role_permissions')
                        ->where('association_id', $assocId)
                        ->where('role_id', $effectiveRole->id)
                        ->pluck('permission_id');
                    $rolePermissionNames = Permission::withoutGlobalScopes()
                        ->whereIn('id', $customPermIds)
                        ->pluck('nom')
                        ->all();
                } else {
                    $rolePermissionNames = $effectiveRole->permissions()->withoutGlobalScopes()->pluck('permissions.nom')->all();
                }
            } else {
                $rolePermissionNames = $effectiveRole->permissions()->withoutGlobalScopes()->pluck('permissions.nom')->all();
            }
        }

        $rolePermissionIds = $allPermissions
            ->filter(fn ($perm) => in_array($perm->nom, $rolePermissionNames, true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        $targetUser = $user->load(['roleModel' => fn ($q) => $q->withoutGlobalScopes()]);
        if ($effectiveRole) {
            $targetUser->setRelation('roleModel', $effectiveRole);
        }

        return Inertia::render('Administration/UserPermissions/Show', [
            'targetUser' => $targetUser,
            'allPermissions' => $allPermissions,
            'userPerms' => $userPerms,
            'rolePermissionIds' => $rolePermissionIds,
            'roleHasAllPermissions' => $user->isAssociationAdmin(),
            'canOverrideLocked' => (bool) Auth::user()?->isSuperAdmin(),
            'isSelfTarget' => (int) $user->id === (int) Auth::id(),
        ]);
    }

    public function updateUserPermission(Request $request, Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $user->association_id !== (int) $assocId) {
            abort(403);
        }

        $validated = $request->validate([
            'permission_id' => 'required|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $permissionCheck = Permission::withoutGlobalScopes()->find($validated['permission_id']);
        if ($permissionCheck && \App\Models\Users::isPlatformPermissionName((string) $permissionCheck->nom)) {
            abort(403, 'Les permissions plateforme sont réservées au Super Administrateur.');
        }

        $actor = Auth::user();
        $isSuperAdmin = (bool) $actor?->isSuperAdmin();
        $isPlatformAdmin = (bool) $actor?->isPlatformAdmin();
        if ((int) $user->id === (int) $actor?->id && ! $isSuperAdmin) {
            abort(403, 'Vous ne pouvez pas modifier vos propres permissions.');
        }

        // Tout droit modifié par le Super Administrateur ou un Administrateur plateforme
        // est verrouillé : le Gestionnaire ne peut plus ni le modifier ni le réinitialiser.
        $shouldLock = $isSuperAdmin || $isPlatformAdmin || ! (bool) $validated['autorise'];

        $permissionIdsToCheck = $permissionCheck
            ? Permission::withoutGlobalScopes()->where('nom', $permissionCheck->nom)->pluck('id')->all()
            : [$validated['permission_id']];

        $hasLockedOverride = UserPermission::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereIn('permission_id', $permissionIdsToCheck)
            ->where('locked_by_superadmin', true)
            ->exists();

        // Un droit verrouillé (par le superadministrateur, un administrateur plateforme
        // ou révoqué) ne peut être modifié que par le superadministrateur.
        if (! $isSuperAdmin && $hasLockedOverride) {
            abort(403, 'Ce droit est verrouillé par la plateforme ; seul le superadministrateur peut le modifier.');
        }

        UserPermission::updateOrCreate(
            ['user_id' => $user->id, 'permission_id' => $validated['permission_id']],
            [
                'association_id' => $assocId,
                'autorise' => $validated['autorise'],
                'locked_by_superadmin' => $shouldLock,
            ]
        );

        $permission = Permission::withoutGlobalScopes()->find($validated['permission_id']);

        $this->logAudit(
            'modification_permission_utilisateur',
            'Users',
            $user->id,
            null,
            [
                'utilisateur' => $user->name,
                'permission' => $permission?->nom,
                'autorise' => (bool) $validated['autorise'],
                'verrouille_par_superadmin' => $shouldLock,
            ]
        );

        return back()->with('success', 'Droit mis à jour pour l\'utilisateur.');
    }

    /**
     * Accorder ou révoquer toutes les permissions d'un groupe pour un utilisateur.
     */
    public function updateUserPermissionsBulk(Request $request, Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $user->association_id !== (int) $assocId) {
            abort(403);
        }

        $actor = Auth::user();
        $isSuperAdmin = (bool) $actor?->isSuperAdmin();
        $isPlatformAdmin = (bool) $actor?->isPlatformAdmin();
        if ((int) $user->id === (int) $actor?->id && ! $isSuperAdmin) {
            abort(403, 'Vous ne pouvez pas modifier vos propres permissions.');
        }

        $validated = $request->validate([
            'permission_ids' => 'required|array|min:1',
            'permission_ids.*' => 'integer|exists:permissions,id',
            'autorise' => 'required|boolean',
        ]);

        $autorise = (bool) $validated['autorise'];
        $shouldLock = $isSuperAdmin || $isPlatformAdmin || ! $autorise;
        $updated = 0;

        $permissions = Permission::withoutGlobalScopes()
            ->whereIn('id', $validated['permission_ids'])
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->get();

        foreach ($permissions as $permission) {
            $sameNameIds = Permission::withoutGlobalScopes()
                ->where('nom', $permission->nom)
                ->pluck('id')
                ->all();

            $hasLockedOverride = UserPermission::withoutGlobalScopes()
                ->where('user_id', $user->id)
                ->whereIn('permission_id', $sameNameIds)
                ->where('locked_by_superadmin', true)
                ->exists();

            if (! $isSuperAdmin && $hasLockedOverride) {
                continue;
            }

            UserPermission::updateOrCreate(
                ['user_id' => $user->id, 'permission_id' => $permission->id],
                [
                    'association_id' => $assocId,
                    'autorise' => $autorise,
                    'locked_by_superadmin' => $shouldLock,
                ]
            );
            $updated++;
        }

        $this->logAudit(
            'modification_permissions_utilisateur_groupe',
            'Users',
            $user->id,
            null,
            [
                'utilisateur' => $user->name,
                'nombre' => $updated,
                'autorise' => $autorise,
            ]
        );

        return back()->with('success', "{$updated} permission(s) mise(s) à jour pour l'utilisateur.");
    }

    /**
     * Réinitialiser une ou plusieurs permissions individuelles à l'état de base du rôle.
     */
    public function resetUserPermissions(Request $request, Users $user)
    {
        $this->checkAssociationAdmin();
        $assocId = Auth::user()->effectiveAssociationId();

        if ((int) $user->association_id !== (int) $assocId) {
            abort(403);
        }

        $actor = Auth::user();
        $isSuperAdmin = (bool) $actor?->isSuperAdmin();
        if ((int) $user->id === (int) $actor?->id && ! $isSuperAdmin) {
            abort(403, 'Vous ne pouvez pas modifier vos propres permissions.');
        }

        $validated = $request->validate([
            'permission_id' => 'nullable|integer|exists:permissions,id',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => 'integer|exists:permissions,id',
        ]);

        $ids = collect($validated['permission_ids'] ?? []);
        if (! empty($validated['permission_id'])) {
            $ids->push((int) $validated['permission_id']);
        }
        $ids = $ids->map(fn ($id) => (int) $id)->unique()->values()->all();

        if (empty($ids)) {
            return back()->with('error', 'Aucune permission sélectionnée.');
        }

        $query = UserPermission::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->whereIn('permission_id', $ids);

        if (! $isSuperAdmin) {
            $lockedNames = UserPermission::withoutGlobalScopes()
                ->join('permissions', 'permissions.id', '=', 'user_permissions.permission_id')
                ->where('user_permissions.user_id', $user->id)
                ->where('user_permissions.locked_by_superadmin', true)
                ->pluck('permissions.nom')
                ->all();

            if (! empty($lockedNames)) {
                $lockedIds = Permission::withoutGlobalScopes()
                    ->whereIn('nom', $lockedNames)
                    ->pluck('id')
                    ->all();
                $query->whereNotIn('permission_id', $lockedIds);
            }

            $query->where('locked_by_superadmin', false);
        }

        $deleted = $query->delete();

        $this->logAudit(
            'reinitialisation_permissions_utilisateur',
            'Users',
            $user->id,
            null,
            [
                'utilisateur' => $user->name,
                'nombre' => $deleted,
            ]
        );

        return back()->with('success', "{$deleted} permission(s) réinitialisée(s) à l'état de base du rôle.");
    }

    /**
     * Moyens de paiement de l'association (Voir globaux + gérer les siens)
     */
    private function checkPermOrAdmin(string ...$permissions)
    {
        $user = Auth::user();
        if (! $user) {
            abort(401);
        }
        // hasPermission() tient compte des verrouillages du Super Admin :
        // l'administrateur d'association ne peut pas les contourner.
        if (method_exists($user, 'hasPermission')) {
            foreach ($permissions as $permission) {
                if ($user->hasPermission($permission)) {
                    return;
                }
            }
        }
        abort(403, "Action non autorisée : permission '".implode(' ou ', $permissions)."' requise.");
    }

    public function moyensPaiement()
    {
        $this->checkPermOrAdmin('voir_moyens_paiement', 'consulter_moyens_paiement');
        $assocId = Auth::user()->effectiveAssociationId();

        $overrides = AssociationMoyenPaiement::where('association_id', $assocId)
            ->pluck('statut', 'moyen_paiement_id')
            ->toArray();

        $moyens = MoyenPaiement::where('plateforme_seulement', false)
            ->where(function ($q) {
                $q->where('est_global', true)
                    ->orWhereNull('association_id');
            })
            ->orderBy('nom_paiement')
            ->get()
            ->map(function ($m) use ($overrides) {
                $statutEffectif = $overrides[$m->id] ?? $m->statut;

                if ($m->statut !== 'actif') {
                    $statutEffectif = 'inactif';
                }

                return [
                    'id' => $m->id,
                    'code_paiement' => $m->code_paiement,
                    'nom_paiement' => $m->nom_paiement,
                    'description' => $m->description,
                    'type_paiement' => $m->type_paiement,
                    'fournisseur' => $m->fournisseur ?? ($m->type_paiement === 'en_ligne' ? 'cinetpay' : 'manuel'),
                    'statut_global' => $m->statut,
                    'statut_effectif' => $statutEffectif,
                ];
            });

        return Inertia::render('Administration/MoyensPaiement/Index', [
            'moyens' => $moyens,
        ]);
    }

    public function storeMoyenPaiement(Request $request)
    {
        abort(403, 'La création de moyens de paiement est réservée au Super Administrateur.');
    }

    public function updateMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        abort(403, 'La modification des moyens de paiement est réservée au Super Administrateur.');
    }

    public function toggleMoyenPaiement(Request $request, MoyenPaiement $moyen)
    {
        $assocId = Auth::user()->effectiveAssociationId();

        if (! $moyen->est_global && $moyen->association_id !== null) {
            abort(403);
        }

        if ($moyen->statut !== 'actif') {
            return back()->with('error', 'Ce moyen de paiement est désactivé par la plateforme.');
        }

        $current = AssociationMoyenPaiement::where('association_id', $assocId)
            ->where('moyen_paiement_id', $moyen->id)
            ->value('statut') ?? $moyen->statut;

        $nouveauStatut = $current === 'actif' ? 'inactif' : 'actif';
        $this->checkPermOrAdmin($nouveauStatut === 'actif' ? 'activer_moyen_paiement' : 'desactiver_moyen_paiement');

        AssociationMoyenPaiement::updateOrCreate(
            ['association_id' => $assocId, 'moyen_paiement_id' => $moyen->id],
            ['statut' => $nouveauStatut]
        );

        $this->logAudit(
            $nouveauStatut === 'actif' ? 'activation_moyen_paiement' : 'desactivation_moyen_paiement',
            'MoyenPaiement',
            $moyen->id,
            null,
            ['nom_paiement' => $moyen->nom_paiement, 'statut' => $nouveauStatut]
        );

        return back()->with('success', 'Statut du moyen de paiement mis à jour.');
    }
}
