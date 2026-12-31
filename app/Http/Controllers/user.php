<?php

namespace App\Http\Controllers;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Services\MfaChallengeService;
use App\Services\PlatformSecuritySettingsService;
use App\Services\TemporaryPasswordService;
use App\Support\AccountStatus;
use App\Support\AssociationSubscriptionReturn;
use App\Support\DateFr;
use App\Support\LoginIdentity;
use App\Support\PerPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\UserPermission;
use Modules\Members\Models\members;

class user extends Controller
{
    /**
     * Affichage de la liste des utilisateurs (Image 10)
     */
    public function index(Request $request)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $canList = $authUser->isSuperAdmin()
            || (method_exists($authUser, 'hasPermission') && (
                $authUser->hasPermission('voir_utilisateurs')
                || $authUser->hasPermission('creer_utilisateur')
            ));

        if (! $canList) {
            abort(403, "Action non autorisée : permission 'voir_utilisateurs' requise.");
        }

        $assocId = $authUser?->effectiveAssociationId();
        if ($assocId === null) {
            $request->session()->flash('info', 'Sélectionnez une association active pour gérer ses utilisateurs.');

            return Inertia::render('Utilisateurs/Index', [
                'users' => [],
                'roles' => [],
                'statutsUsers' => [],
                'statutsUsersActifs' => [],
                'membres' => [],
                'permissions' => [],
            ]);
        }
        $allStatuts = StatutUser::withoutGlobalScopes()->where(function ($q) use ($assocId) {
            $q->where('association_id', $assocId)->orWhereNull('association_id');
        })->orderBy('id')->get();
        $globals = $allStatuts->whereNull('association_id')->values();
        $locals = $allStatuts->whereNotNull('association_id')->keyBy('code_statut');
        $statutsUsers = collect();
        foreach ($globals as $global) {
            $local = $locals->get($global->code_statut);
            $effective = clone $global;
            $effective->id = $local ? $local->id : $global->id;
            $effective->source_id = $global->id;
            $effective->override_id = $local?->id;
            $effective->actif = $global->actif ? ($local ? (bool) $local->actif : (bool) $global->actif) : false;
            $effective->description_statut = $local && $local->description_statut ? $local->description_statut : $global->description_statut;
            $effective->peut_modifier = false;
            $effective->peut_toggle = (bool) $global->actif;
            $effective->est_global = true;
            $effective->global_actif = (bool) $global->actif;
            $effective->personnalise = (bool) $local;
            $statutsUsers->push($effective);
        }
        foreach ($locals as $code => $local) {
            if ($globals->firstWhere('code_statut', $code)) {
                continue;
            }
            $local->peut_modifier = (int) $local->association_id === (int) $assocId;
            $local->peut_toggle = (int) $local->association_id === (int) $assocId;
            $local->est_global = false;
            $local->global_actif = true;
            $local->personnalise = true;
            $statutsUsers->push($local);
        }
        $statutsUsers = $statutsUsers->values();

        $statutsById = $statutsUsers->keyBy('id');
        $statutsBySourceId = $statutsUsers->filter(fn ($s) => isset($s->source_id))->keyBy('source_id');
        $statutsByCode = $statutsUsers->keyBy(fn ($s) => strtolower((string) $s->code_statut));
        $defaultActifStatut = $statutsByCode->get('actif');

        $perPage = PerPage::resolve($request);

        $users = Users::with([
            'roleModel' => fn ($q) => $q->withoutGlobalScopes(),
            'statutModel' => fn ($q) => $q->withoutGlobalScopes(),
        ])
            ->where('association_id', $assocId)
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString()
            ->through(function ($u) use ($statutsById, $statutsBySourceId, $defaultActifStatut) {
                $effectiveStatut = $u->statut_id
                    ? ($statutsById->get($u->statut_id) ?? $statutsBySourceId->get($u->statut_id))
                    : $defaultActifStatut;
                $resolvedStatutId = $effectiveStatut ? $effectiveStatut->id : $u->statut_id;
                $statutNom = $effectiveStatut
                    ? ($effectiveStatut->description_statut ?: $effectiveStatut->code_statut)
                    : ($u->statutModel ? ($u->statutModel->description_statut ?: $u->statutModel->code_statut) : 'Actif');
                $statutCode = $effectiveStatut
                    ? strtolower((string) $effectiveStatut->code_statut)
                    : ($u->statutModel ? strtolower((string) $u->statutModel->code_statut) : 'actif');

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'role' => $u->roleModel ? $u->roleModel->nom : $u->role,
                    'role_id' => $u->role_id,
                    'role_actif' => $u->role_id ? ($u->effectiveRole() !== null) : true,
                    'statut_id' => $resolvedStatutId,
                    'statut_nom' => $statutNom,
                    'statut_code' => $statutCode,
                    'actif' => AccountStatus::isUserAllowed($u),
                    'created_at' => DateFr::dateTime($u->created_at),
                    'last_login_at' => $u->last_login_at ? DateFr::dateTime($u->last_login_at) : 'Jamais',
                ];
            });

        $associationId = $assocId;
        $roles = Role::withoutGlobalScopes()->where(function ($q) use ($associationId) {
            $q->where('association_id', $associationId)
                ->orWhereNull('association_id');
        })->whereNotIn('nom', ['platform_admin', 'super_admin'])->whereNull('deleted_at')->where('statut', true)
            ->orderByRaw('association_id IS NULL')
            ->get()
            ->filter(function ($role) use ($associationId) {
                if ($role->association_id !== null || $associationId === null) {
                    return true;
                }

                $associationStatus = DB::table('association_role_settings')
                    ->where('association_id', $associationId)
                    ->where('role_id', $role->id)
                    ->value('actif');

                return $associationStatus === null || (bool) $associationStatus;
            })
            ->values();

        $membres = members::where('statut', 'actif')->get()->map(fn ($m) => [
            'id' => $m->id,
            'nom' => $m->prenom.' '.$m->nom,
        ]);

        $permissions = Permission::withoutGlobalScopes()
            ->where(function ($q) use ($assocId) {
                $q->whereNull('association_id')->orWhere('association_id', $assocId);
            })
            ->where('nom', 'not like', '%_plateforme')
            ->where('nom', 'not like', 'plateforme.%')
            ->orderBy('groupe')
            ->orderBy('description')
            ->get()
            ->unique('nom')
            ->values()
            ->map(fn ($p) => [
                'id' => $p->id,
                'nom' => $p->nom,
                'description' => $p->description,
                'groupe' => $p->groupe,
            ]);

        return Inertia::render('Utilisateurs/Index', [
            'users' => $users,
            'roles' => $roles,
            'statutsUsers' => $statutsUsers,
            'statutsUsersActifs' => $statutsUsers->where('actif', true)->values(),
            'membres' => $membres,
            'permissions' => $permissions,
        ]);
    }

    /**
     * Création d'un nouvel utilisateur
     */
    public function store(Request $request, TemporaryPasswordService $temporaryPasswords)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $canCreate = $authUser->isSuperAdmin()
            || $authUser->isAssociationAdmin()
            || (method_exists($authUser, 'hasPermission') && $authUser->hasPermission('creer_utilisateur'));

        if (! $canCreate) {
            abort(403, "Action non autorisée : permission 'creer_utilisateur' requise.");
        }

        $associationId = $authUser->effectiveAssociationId();
        if ($associationId === null) {
            return back()->with('error', "Aucune association active sélectionnée. Impossible de créer un utilisateur sans contexte d'association.");
        }

        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users,email',
            'role_id' => [
                'nullable',
                // Le rôle doit être global ou appartenir à l'association de l'admin.
                Rule::exists('roles', 'id')->where(function ($query) use ($associationId) {
                    $query->whereNull('deleted_at')->where(function ($roleQuery) use ($associationId) {
                        $roleQuery->whereNull('association_id');
                        $roleQuery->orWhere('association_id', $associationId);
                    });
                }),
            ],
            'role' => 'nullable|string',
            'statut_id' => [
                'nullable',
                Rule::exists('statuts_users', 'id')->where(function ($query) use ($associationId) {
                    $query->where(function ($q) use ($associationId) {
                        $q->whereNull('association_id')->orWhere('association_id', $associationId);
                    });
                }),
            ],
            'member_id' => 'nullable|integer',
            'permission_ids' => 'nullable|array',
            'permission_ids.*' => [
                'integer',
                Rule::exists('permissions', 'id')->where(function ($query) use ($associationId) {
                    $query->where(function ($q) use ($associationId) {
                        $q->whereNull('association_id')->orWhere('association_id', $associationId);
                    })->where('nom', 'not like', '%_plateforme')
                        ->where('nom', 'not like', 'plateforme.%');
                }),
            ],
        ]);

        $roleName = null;
        $role = null;
        if (! empty($data['role_id'])) {
            $role = Role::withoutGlobalScopes()->find($data['role_id']);
        } elseif (! empty($data['role'])) {
            $requestedRole = strtolower(trim((string) $data['role']));
            if (in_array($requestedRole, ['platform_admin', 'super_admin'], true)) {
                return back()->withErrors([
                    'role' => 'Ce rôle ne peut pas être attribué depuis cet écran.',
                ])->withInput();
            }
            $role = Role::withoutGlobalScopes()
                ->where(function ($q) use ($associationId) {
                    $q->where('association_id', $associationId)->orWhereNull('association_id');
                })
                ->whereRaw('LOWER(nom) = ?', [$requestedRole])
                ->whereNull('deleted_at')
                ->orderByRaw('association_id IS NULL')
                ->first();
        }

        if (! $role) {
            $role = Role::premierRoleAssociation();
        }

        if ($role && ! $role->statut) {
            return back()->withErrors([
                'role_id' => "Le rôle « {$role->nom} » est suspendu et ne peut pas être attribué.",
            ])->withInput();
        }
        if ($role && ! $this->roleAvailableForAssociation($role, $associationId)) {
            return back()->withErrors([
                'role_id' => "Le rôle de base « {$role->nom} » est désactivé pour cette association.",
            ])->withInput();
        }
        $roleName = $role?->nom ?? 'gestionnaire';

        $statutId = $data['statut_id'] ?? AccountStatus::resolveUserStatutId($associationId, AccountStatus::EN_ATTENTE);

        // L'association est toujours imposée par le serveur : impossible de créer
        // un compte plateforme (association_id = null) depuis cet écran.
        $newUser = Users::create([
            'association_id' => $associationId,
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Str::password(24, letters: true, numbers: true, symbols: true, spaces: false),
            'role_id' => $role?->id,
            'statut_id' => $statutId,
            'role' => $roleName,
            'force_password_change' => true,
            'mfa_enabled' => true,
        ]);
        $temporaryPasswords->issue($newUser);

        $permissionIds = collect($data['permission_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();
        foreach ($permissionIds as $permissionId) {
            UserPermission::updateOrCreate(
                ['user_id' => $newUser->id, 'permission_id' => $permissionId],
                [
                    'association_id' => $associationId,
                    'autorise' => true,
                    'locked_by_superadmin' => false,
                ]
            );
        }

        // Audit Log
        AuditLog::create([
            'association_id' => $authUser?->effectiveAssociationId(),
            'user_id' => $authUser?->id,
            'action' => 'creation_utilisateur',
            'model_type' => 'Users',
            'model_id' => $newUser->id,
            'nouvelles_valeurs' => [
                'email' => $newUser->email,
                'role' => $roleName,
                'permission_ids' => $permissionIds->all(),
            ],
            'ip_address' => $request->ip(),
        ]);

        $message = "Utilisateur « {$newUser->name} » créé avec succès.";
        if ($permissionIds->isNotEmpty()) {
            $message .= ' '.$permissionIds->count().' permission(s) individuelle(s) ont été accordées.';
        }

        return redirect()->back()->with('success', $message);
    }

    /**
     * Attribuer / modifier le rôle et le statut d'un utilisateur
     */
    public function assignRole(Request $request, Users $user)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $canAssign = $authUser->isSuperAdmin()
            || (method_exists($authUser, 'hasPermission') && $authUser->hasPermission('gerer_roles'));

        if (! $canAssign) {
            abort(403, 'Action non autorisée.');
        }

        if ($authUser->effectiveAssociationId() !== null && (int) $user->association_id !== (int) $authUser->effectiveAssociationId()) {
            abort(403);
        }

        if ($user->isSuperAdmin() || $user->isPlatformAdmin() || $user->association_id === null) {
            abort(403);
        }

        if ((int) $authUser->id === (int) $user->id) {
            return back()->with('error', 'Vous ne pouvez pas modifier votre propre rôle.');
        }

        $validated = $request->validate([
            'role_id' => [
                'required',
                // Le rôle doit être global ou appartenir à l'association ciblée.
                Rule::exists('roles', 'id')->where(function ($query) use ($authUser) {
                    $query->whereNull('deleted_at')->where(function ($roleQuery) use ($authUser) {
                        $roleQuery->whereNull('association_id');
                        if ($authUser->effectiveAssociationId() !== null) {
                            $roleQuery->orWhere('association_id', $authUser->effectiveAssociationId());
                        }
                    });
                }),
            ],
            'statut_id' => [
                'nullable',
                Rule::exists('statuts_users', 'id')->where(function ($query) use ($user) {
                    $query->where('actif', true)->where(function ($statutQuery) use ($user) {
                        $statutQuery->whereNull('association_id');
                        if ($user->association_id !== null) {
                            $statutQuery->orWhere('association_id', $user->association_id);
                        }
                    });
                }),
            ],
        ]);

        $role = Role::withoutGlobalScopes()->findOrFail($validated['role_id']);
        $ancienRole = $user->role;

        if (! $role->statut) {
            return back()->with('error', "Le rôle « {$role->nom} » est suspendu et ne peut pas être attribué.");
        }
        if (! $this->roleAvailableForAssociation($role, $user->association_id)) {
            return back()->with('error', "Le rôle de base « {$role->nom} » est désactivé pour cette association.");
        }

        $user->update([
            'role_id' => $role->id,
            'role' => $role->nom,
            'statut_id' => $validated['statut_id'] ?? $user->statut_id,
        ]);

        AuditLog::create([
            'association_id' => $authUser?->effectiveAssociationId() ?? $user->association_id,
            'user_id' => $authUser?->id,
            'action' => 'attribution_role_utilisateur',
            'model_type' => 'Users',
            'model_id' => $user->id,
            'anciennes_valeurs' => ['role' => $ancienRole],
            'nouvelles_valeurs' => ['role' => $role->nom, 'role_id' => $role->id],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Rôle « {$role->nom} » attribué à {$user->name}.");
    }

    private function roleAvailableForAssociation(Role $role, ?int $associationId): bool
    {
        $nom = strtolower((string) $role->nom);
        if (in_array($nom, ['platform_admin', 'super_admin'], true)) {
            return false;
        }

        if ($role->association_id !== null || $associationId === null) {
            return true;
        }

        $associationStatus = DB::table('association_role_settings')
            ->where('association_id', $associationId)
            ->where('role_id', $role->id)
            ->value('actif');

        return $associationStatus === null || (bool) $associationStatus;
    }

    /**
     * Activer / désactiver directement un utilisateur depuis la liste.
     */
    public function toggleStatut(Request $request, Users $user)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $canToggle = $authUser->isSuperAdmin()
            || (method_exists($authUser, 'hasPermission') && (
                $authUser->hasPermission('gerer_roles')
                || $authUser->hasPermission('modifier_utilisateur')
            ));

        if (! $canToggle) {
            abort(403, 'Action non autorisée.');
        }

        if ($authUser->effectiveAssociationId() !== null && (int) $user->association_id !== (int) $authUser->effectiveAssociationId()) {
            abort(403);
        }

        if ((int) $authUser->id === (int) $user->id) {
            return back()->with('error', 'Vous ne pouvez pas modifier votre propre statut.');
        }

        if ($user->isSuperAdmin() || $user->isPlatformAdmin() || $user->association_id === null) {
            abort(403);
        }

        $etaitActif = AccountStatus::isUserAllowed($user);
        $code = $etaitActif ? 'desactive' : 'actif';

        $statut = StatutUser::withoutGlobalScopes()
            ->where('code_statut', $code)
            ->where(function ($query) use ($user) {
                $query->whereNull('association_id');
                if ($user->association_id !== null) {
                    $query->orWhere('association_id', $user->association_id);
                }
            })
            ->orderByRaw('association_id IS NULL')
            ->first();

        if (! $statut) {
            $statut = StatutUser::withoutGlobalScopes()->create([
                'association_id' => $user->association_id,
                'code_statut' => $code,
                'description_statut' => $code === 'actif' ? 'Utilisateur actif' : 'Utilisateur désactivé',
                'est_defaut' => $code === 'actif',
            ]);
        }

        $user->update(['statut_id' => $statut->id]);

        AuditLog::create([
            'association_id' => $user->association_id,
            'user_id' => $authUser->id,
            'action' => $etaitActif ? 'desactivation_utilisateur' : 'activation_utilisateur',
            'model_type' => 'Users',
            'model_id' => $user->id,
            'anciennes_valeurs' => ['statut' => $etaitActif ? 'actif' : 'inactif'],
            'nouvelles_valeurs' => ['statut' => $code],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', $etaitActif
            ? "{$user->name} a été désactivé."
            : "{$user->name} a été activé.");
    }

    /**
     * Changer le statut d'un utilisateur depuis la liste (select rapide).
     */
    public function updateStatut(Request $request, Users $user)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $canManage = $authUser->isSuperAdmin()
            || (method_exists($authUser, 'hasPermission') && (
                $authUser->hasPermission('modifier_utilisateur')
                || $authUser->hasPermission('gerer_roles')
            ));

        if (! $canManage) {
            abort(403, 'Action non autorisée.');
        }

        if ($authUser->effectiveAssociationId() !== null && (int) $user->association_id !== (int) $authUser->effectiveAssociationId()) {
            abort(403);
        }

        if ((int) $authUser->id === (int) $user->id) {
            return back()->with('error', 'Vous ne pouvez pas modifier votre propre statut.');
        }

        if ($user->isSuperAdmin() || $user->isPlatformAdmin() || $user->association_id === null) {
            abort(403);
        }

        $data = $request->validate([
            'statut_id' => 'required|integer',
        ]);

        // Le statut doit être actif et appartenir à l'association de l'utilisateur
        // (ou être un statut global).
        $statut = StatutUser::withoutGlobalScopes()
            ->where('id', $data['statut_id'])
            ->where('actif', true)
            ->where(function ($query) use ($user) {
                $query->whereNull('association_id');
                if ($user->association_id !== null) {
                    $query->orWhere('association_id', $user->association_id);
                }
            })
            ->first();

        if (! $statut) {
            return back()->with('error', 'Ce statut n\'est pas disponible pour cet utilisateur.');
        }

        $ancienCode = AccountStatus::userCode($user);
        $user->update(['statut_id' => $statut->id]);

        AuditLog::create([
            'association_id' => $user->association_id,
            'user_id' => $authUser->id,
            'action' => 'changement_statut_utilisateur',
            'model_type' => 'Users',
            'model_id' => $user->id,
            'anciennes_valeurs' => ['statut' => $ancienCode],
            'nouvelles_valeurs' => ['statut' => strtolower((string) $statut->code_statut), 'statut_id' => $statut->id],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', "Statut de {$user->name} mis à jour.");
    }

    /**
     * Connexion multi-portails (Super Admin, Gestionnaires/Admins d'association, Membres)
     */
    public function login(Request $request, MfaChallengeService $mfa, AssociationSubscriptionAccessService $subscriptionAccess)
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));

        $maxLoginAttempts = app(PlatformSecuritySettingsService::class)->limite('login_max_attempts');
        $loginKey = 'login:'.sha1($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($loginKey, $maxLoginAttempts)) {
            return response()->json([
                'message' => 'Trop de tentatives de connexion. Veuillez réessayer dans une minute.',
            ], 429);
        }

        // 1. Essayer d'abord la connexion Utilisateur / Super Admin / Gestionnaire (guard 'web')
        if (Auth::guard('web')->attempt(['email' => $data['email'], 'password' => $data['password']])) {
            Auth::guard('member')->logout();
            $request->session()->regenerate();
            $authUser = Auth::guard('web')->user();

            if ($authUser->isSuperAdmin()) {
                $request->session()->forget('active_association_id');
            }

            $subscriptionExpired = $subscriptionAccess->isExpired($authUser->association);
            $subscriptionRecovery = $subscriptionExpired && $subscriptionAccess->canRecover($authUser);

            if (($subscriptionExpired || AccountStatus::isAssociationSuspended($authUser->association))
                && ! $subscriptionRecovery
            ) {
                Auth::guard('web')->logout();

                return response()->json([
                    'message' => AccountStatus::suspendedMessage(),
                ], 403);
            }

            if ($subscriptionRecovery) {
                AssociationSubscriptionReturn::remember($request, (int) $authUser->effectiveAssociationId());
            }

            // Vérifier le statut du compte (bloqué, désactivé, radié...)
            if (! AccountStatus::isUserAllowed($authUser)) {
                Auth::guard('web')->logout();

                return response()->json([
                    'message' => AccountStatus::denialMessage(),
                ], 403);
            }

            // Vérifier que le rôle dynamique n'est pas suspendu
            if (! AccountStatus::isRoleAllowed($authUser)) {
                Auth::guard('web')->logout();

                return response()->json([
                    'message' => AccountStatus::roleSuspendedMessage(),
                ], 403);
            }

            // Déterminer la redirection (selon les permissions réelles)
            $redirect = $authUser->force_password_change
                ? '/mot-de-passe-obligatoire'
                : ($authUser->isSuperAdmin() ? '/super-admin/dashboard' : $authUser->homePath());

            if ($authUser->force_password_change
                && (! $authUser->temporary_password_expires_at || $authUser->temporary_password_expires_at->isPast())
            ) {
                Auth::guard('web')->logout();

                return response()->json([
                    'message' => 'Votre mot de passe temporaire a expiré. Demandez-en un nouveau par e-mail.',
                ], 401);
            }

            if (! $authUser->force_password_change && $authUser->requiresMfa()) {
                $mfa->issue($authUser, 'web', $request);
                Auth::guard('web')->logout();
                Auth::guard('member')->logout();
                $request->session()->regenerate();

                return response()->json([
                    'message' => 'Une demande de confirmation a été envoyée à votre adresse e-mail.',
                    'mfa_required' => true,
                    'redirect' => '/mfa/verify',
                ]);
            }

            if (! $authUser->force_password_change) {
                $subscriptionRedirect = AssociationSubscriptionReturn::destination($request, $authUser, consume: true);
                if ($subscriptionRedirect) {
                    $redirect = $subscriptionRedirect;
                } elseif (! $authUser->isSuperAdmin() && ! $authUser->isPlatformAdmin()) {
                    $redirect = app(IdentitySpaceService::class)->postLoginRedirect(
                        $request,
                        LoginIdentity::fromUser($authUser)
                    );
                } elseif ($authUser->isPlatformAdmin()) {
                    $redirect = $authUser->homePath();
                }
            }

            $authUser->update(['last_login_at' => now()]);
            AccountStatus::promotePendingUserToActive($authUser);

            // Audit log connexion
            AuditLog::create([
                'association_id' => $authUser->effectiveAssociationId(),
                'user_id' => $authUser->id,
                'action' => 'connexion_utilisateur',
                'ip_address' => $request->ip(),
            ]);

            return response()->json([
                'message' => 'connexion reussi',
                'user' => $authUser,
                'user_type' => $authUser->isSuperAdmin() ? 'super_admin' : 'association_user',
                'force_password_change' => (bool) $authUser->force_password_change,
                'redirect' => $redirect,
            ]);
        }

        // 2. Si échec, essayer la connexion Membre (guard 'member')
        if (Auth::guard('member')->attempt(['login' => $data['email'], 'password' => $data['password']])) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $memberAccount = Auth::guard('member')->user();
            $member = $memberAccount->member;

            // Vérifier si l'association du membre est suspendue
            if ($member && (
                $subscriptionAccess->isExpired($member->association)
                || AccountStatus::isAssociationSuspended($member->association)
            )) {
                Auth::guard('member')->logout();

                return response()->json([
                    'message' => AccountStatus::suspendedMessage(),
                ], 403);
            }

            // Vérifier le statut du membre et l'activation de son compte
            // (si multi-associations, on laisse passer tant qu'au moins une association est active).
            $activeMembers = app(ActiveMemberResolver::class)->availableMembers(
                LoginIdentity::fromMemberAccount($memberAccount)
            );
            if (! $memberAccount->actif || ($activeMembers->isEmpty() && (! $member || ! AccountStatus::isMemberAllowed($member)))) {
                Auth::guard('member')->logout();

                return response()->json([
                    'message' => $member ? AccountStatus::memberSuspendedDenialMessage($member) : AccountStatus::denialMessage(),
                ], 403);
            }

            if ($memberAccount->force_password_change
                && (! $memberAccount->temporary_password_expires_at || $memberAccount->temporary_password_expires_at->isPast())
            ) {
                Auth::guard('member')->logout();

                return response()->json([
                    'message' => 'Votre mot de passe temporaire a expiré. Demandez-en un nouveau par e-mail.',
                ], 401);
            }

            if (! $memberAccount->force_password_change && $memberAccount->requiresMfa()) {
                $mfa->issue($memberAccount, 'member', $request);
                Auth::guard('member')->logout();
                Auth::guard('web')->logout();
                $request->session()->regenerate();

                return response()->json([
                    'message' => 'Une demande de confirmation a été envoyée à votre adresse e-mail.',
                    'mfa_required' => true,
                    'redirect' => '/mfa/verify',
                ]);
            }

            $redirect = $memberAccount->force_password_change
                ? '/mot-de-passe-obligatoire'
                : app(IdentitySpaceService::class)->postLoginRedirect(
                    $request,
                    LoginIdentity::fromMemberAccount($memberAccount)
                );

            return response()->json([
                'message' => 'connexion reussi',
                'user' => [
                    'id' => $memberAccount->id,
                    'name' => $member ? "{$member->prenom} {$member->nom}" : $memberAccount->login,
                    'email' => $memberAccount->login,
                    'role' => 'membre',
                ],
                'user_type' => 'membre',
                'force_password_change' => (bool) $memberAccount->force_password_change,
                'redirect' => $redirect,
            ]);
        }

        RateLimiter::hit($loginKey, 60);

        return response()->json([
            'message' => 'Identifiants incorrects. Veuillez vérifier votre adresse email et votre mot de passe.',
        ], 401);
    }

    /**
     * Déconnexion utilisateur ou membre
     */
    public function logout(Request $request)
    {
        if (Auth::guard('web')->check()) {
            Auth::guard('web')->logout();
        }
        if (Auth::guard('member')->check()) {
            Auth::guard('member')->logout();
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'deconnexion reussi',
            'redirect' => '/login',
        ]);
    }

    /**
     * Modification du mot de passe
     */
    public function update(Request $request, Users $user)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $data = $request->validate([
            'email' => [
                'required',
                'email',
                Rule::exists('users', 'email')->where(function ($query) use ($authUser) {
                    if ($authUser->effectiveAssociationId() !== null) {
                        $query->where('association_id', $authUser->effectiveAssociationId());
                    }
                }),
            ],
            'password' => ['required', 'string', Password::min(10)->mixedCase()->numbers()->symbols()],
            'old_password' => 'nullable|string',
        ]);

        $target = Users::where('email', $data['email'])->firstOrFail();

        $isSelf = (int) $target->id === (int) $authUser->id;

        $canManageOther = $authUser->isSuperAdmin()
            || ($authUser->hasPermission('modifier_utilisateur')
                && (int) $target->association_id === (int) $authUser->effectiveAssociationId());

        if (! $isSelf && ! $canManageOther) {
            abort(403, 'Action non autorisée.');
        }

        // Pour changer son propre mot de passe, l'ancien mot de passe est exigé.
        if ($isSelf && (empty($data['old_password']) || ! Hash::check($data['old_password'], $target->password))) {
            return response()->json([
                'message' => 'L\'ancien mot de passe est obligatoire et doit être correct.',
            ], 422);
        }

        $target->forceFill([
            'password' => Hash::make($data['password']),
            'remember_token' => Str::random(60),
        ])->save();
        $this->revokeOtherSessions((int) $target->id, $isSelf ? $request->session()->getId() : null);

        AuditLog::create([
            'association_id' => $target->association_id,
            'user_id' => $authUser->id,
            'action' => 'changement_mot_de_passe',
            'model_type' => 'Users',
            'model_id' => $target->id,
            'nouvelles_valeurs' => ['email' => $target->email, 'soi_meme' => $isSelf],
            'ip_address' => $request->ip(),
        ]);

        // Ne jamais renvoyer le mot de passe en clair dans la réponse.
        return response()->json([
            'id' => $target->id,
            'message' => 'mot de passe modifié avec succès',
        ]);
    }

    /**
     * Modification du profil utilisateur connecté
     */
    public function updateall(Request $request, Users $user)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $isSelf = (int) $authUser->id === (int) $user->id;
        $canManage = $authUser->isSuperAdmin()
            || ($authUser->hasPermission('modifier_utilisateur')
                && (int) $user->association_id === (int) $authUser->effectiveAssociationId());

        if (! $isSelf && ! $canManage) {
            abort(403, 'Action non autorisée.');
        }

        $data = $request->validate([
            'name' => 'required|string',
            'email' => 'required|email|unique:users,email,'.$user->id,
            'password' => ['nullable', 'string', Password::min(10)->mixedCase()->numbers()->symbols()],
            'old_password' => 'nullable|string',
        ]);

        $updateData = [
            'name' => $data['name'],
            'email' => $data['email'],
        ];

        if (! empty($data['password'])) {
            // L'ancien mot de passe n'est exigé que pour changer le sien.
            if ($isSelf && (empty($data['old_password']) || ! Hash::check($data['old_password'], $user->password))) {
                return back()->withErrors(['old_password' => 'L\'ancien mot de passe est obligatoire et doit être correct pour changer de mot de passe.']);
            }
            $updateData['password'] = Hash::make($data['password']);
            $updateData['remember_token'] = Str::random(60);
        }

        $user->forceFill($updateData)->save();
        if (! empty($data['password'])) {
            $this->revokeOtherSessions((int) $user->id, $isSelf ? $request->session()->getId() : null);
        }

        AuditLog::create([
            'association_id' => $user->association_id,
            'user_id' => $authUser->id,
            'action' => 'modification_profil_utilisateur',
            'model_type' => 'Users',
            'model_id' => $user->id,
            'nouvelles_valeurs' => [
                'name' => $user->name,
                'email' => $user->email,
                'soi_meme' => $isSelf,
                'mot_de_passe' => ! empty($data['password']),
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Profil mis à jour avec succès.');
    }

    /**
     * Page dédiée de consultation et gestion du profil de l'utilisateur connecté.
     */
    public function profil(Request $request)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $authUser->loadMissing(['association', 'roleModel', 'statutModel']);
        $role = $authUser->effectiveRole();

        return Inertia::render('Profil/Index', [
            'profil' => [
                'id' => $authUser->id,
                'name' => $authUser->name,
                'email' => $authUser->email,
                'role' => $role ? $role->nom : ($authUser->isSuperAdmin() ? 'Super Administrateur' : ($authUser->role ?: 'Utilisateur')),
                'association_nom' => $authUser->association ? $authUser->association->nom : 'Plateforme Globale',
                'statut' => $authUser->statutModel ? $authUser->statutModel->libelle : 'Actif',
                'created_at' => DateFr::date($authUser->created_at),
                'last_login_at' => $authUser->last_login_at ? DateFr::dateTime($authUser->last_login_at) : null,
                'is_super_admin' => $authUser->isSuperAdmin(),
                'mfa_enabled' => $authUser->requiresMfa(),
                'mfa_mandatory' => $authUser->isMfaMandatory(),
            ],
            'initialSection' => $request->query('section', 'infos'),
            'mfaUrl' => route('profil.mfa', [], false),
        ]);
    }

    /**
     * Mise à jour des informations générales du profil de l'utilisateur connecté.
     */
    public function updateProfil(Request $request)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255|unique:users,email,'.$authUser->id,
        ]);

        $anciennes = [
            'name' => $authUser->name,
            'email' => $authUser->email,
        ];

        $authUser->update([
            'name' => $data['name'],
            'email' => $data['email'],
        ]);

        AuditLog::create([
            'association_id' => $authUser->association_id,
            'user_id' => $authUser->id,
            'action' => 'modification_profil_utilisateur',
            'model_type' => 'Users',
            'model_id' => $authUser->id,
            'anciennes_valeurs' => $anciennes,
            'nouvelles_valeurs' => [
                'name' => $authUser->name,
                'email' => $authUser->email,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Vos informations personnelles ont été mises à jour.');
    }

    /**
     * Changement du mot de passe de l'utilisateur connecté (ancien mot de passe requis).
     */
    public function updatePassword(Request $request)
    {
        $authUser = Auth::user();
        abort_unless($authUser, 401);

        $data = $request->validate([
            'old_password' => 'required|string',
            'password' => [
                'required',
                'string',
                Password::min(10)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ], [
            'old_password.required' => 'L\'ancien mot de passe est obligatoire.',
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min' => 'Le nouveau mot de passe doit contenir au moins 10 caractères.',
            'password.mixed' => 'Le nouveau mot de passe doit contenir au moins une majuscule et une minuscule.',
            'password.numbers' => 'Le nouveau mot de passe doit contenir au moins un chiffre.',
            'password.symbols' => 'Le nouveau mot de passe doit contenir au moins un caractère spécial.',
            'password.confirmed' => 'La confirmation du nouveau mot de passe ne correspond pas.',
        ]);

        if (! Hash::check($data['old_password'], $authUser->password)) {
            return back()->withErrors([
                'old_password' => 'L\'ancien mot de passe saisi est incorrect.',
            ]);
        }

        $authUser->forceFill([
            'password' => Hash::make($data['password']),
            'force_password_change' => false,
            'temporary_password_expires_at' => null,
            'mfa_code_hash' => null,
            'mfa_expires_at' => null,
            'remember_token' => Str::random(60),
        ])->save();
        $this->revokeOtherSessions((int) $authUser->id, $request->session()->getId());

        AuditLog::create([
            'association_id' => $authUser->association_id,
            'user_id' => $authUser->id,
            'action' => 'changement_mot_de_passe',
            'model_type' => 'Users',
            'model_id' => $authUser->id,
            'nouvelles_valeurs' => [
                'mot_de_passe' => true,
            ],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', 'Votre mot de passe a été modifié avec succès.');
    }

    private function revokeOtherSessions(int $userId, ?string $keepSessionId = null): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        $query = DB::table('sessions')->where('user_id', $userId);
        if ($keepSessionId) {
            $query->where('id', '!=', $keepSessionId);
        }
        $query->delete();
    }
}
