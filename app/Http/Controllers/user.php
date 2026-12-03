<?php

namespace App\Http\Controllers;

use App\Models\Users;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Modules\Members\Models\members;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\MemberAccount;

class user extends Controller
{
    /**
     * Affichage de la liste des utilisateurs (Image 10)
     */
    public function index()
    {
        $authUser = Auth::user();
        if ($authUser && method_exists($authUser, 'hasPermission')) {
            if (!$authUser->hasPermission('creer_utilisateur') && $authUser->role !== 'administrateur' && !$authUser->isAssociationAdmin()) {
                abort(403, "Action non autorisée : permission 'creer_utilisateur' requise.");
            }
        }

        $users = Users::with('roleModel', 'statutModel')
            ->when($authUser && $authUser->association_id, fn($q) => $q->where('association_id', $authUser->association_id))
            ->get()
            ->map(fn ($u) => [
                'id'            => $u->id,
                'name'          => $u->name,
                'email'         => $u->email,
                'role'          => $u->roleModel ? $u->roleModel->nom : $u->role,
                'role_id'       => $u->role_id,
                'statut_id'     => $u->statut_id,
                'statut_nom'    => $u->statutModel ? ($u->statutModel->description_statut ?: $u->statutModel->code_statut) : 'Actif',
                'created_at'    => $u->created_at ? $u->created_at->format('d/m/Y H:i') : '-',
                'last_login_at' => $u->last_login_at ? $u->last_login_at->format('d/m/Y H:i') : 'Jamais',
            ]);

        $roles = Role::where(function($q) use ($authUser) {
            $q->where('association_id', $authUser?->association_id)
              ->orWhereNull('association_id');
        })->where('statut', true)->get();

        $statutsUsers = StatutUser::where(function($q) use ($authUser) {
            $q->where('association_id', $authUser?->association_id)
              ->orWhereNull('association_id');
        })->get();

        $membres = members::where('statut', 'actif')->get()->map(fn ($m) => [
            'id'  => $m->id,
            'nom' => $m->prenom . ' ' . $m->nom,
        ]);

        return Inertia::render('Utilisateurs/Index', [
            'users'        => $users,
            'roles'        => $roles,
            'statutsUsers' => $statutsUsers,
            'membres'      => $membres,
        ]);
    }

    /**
     * Création d'un nouvel utilisateur
     */
    public function store(Request $request)
    {
        $authUser = Auth::user();
        if ($authUser && method_exists($authUser, 'hasPermission')) {
            if (!$authUser->hasPermission('creer_utilisateur') && !$authUser->isAssociationAdmin()) {
                abort(403, "Action non autorisée : permission 'creer_utilisateur' requise.");
            }
        }

        $data = $request->validate([
            'name'      => 'required|string',
            'email'     => 'required|email|unique:users,email',
            'password'  => 'required|string|min:8',
            'role_id'   => 'nullable|exists:roles,id',
            'role'      => 'nullable|string',
            'statut_id' => 'nullable|exists:statuts_users,id',
            'member_id' => 'nullable|integer',
        ]);

        $roleName = $data['role'] ?? 'gestionnaire';
        if (!empty($data['role_id'])) {
            $r = Role::find($data['role_id']);
            if ($r) $roleName = $r->nom;
        }

        $newUser = Users::create([
            'association_id'        => $authUser?->association_id,
            'name'                  => $data['name'],
            'email'                 => $data['email'],
            'password'              => Hash::make($data['password']),
            'role_id'               => $data['role_id'] ?? null,
            'statut_id'             => $data['statut_id'] ?? null,
            'role'                  => $roleName,
            'force_password_change' => false,
        ]);

        // Audit Log
        AuditLog::create([
            'association_id'    => $authUser?->association_id,
            'user_id'           => $authUser?->id,
            'action'            => 'creation_utilisateur',
            'model_type'        => 'Users',
            'model_id'          => $newUser->id,
            'nouvelles_valeurs' => ['email' => $newUser->email, 'role' => $roleName],
            'ip_address'        => $request->ip(),
        ]);

        return redirect()->back()->with('success', 'Utilisateur créé avec succès.');
    }

    /**
     * Attribuer / modifier le rôle et le statut d'un utilisateur
     */
    public function assignRole(Request $request, Users $user)
    {
        $authUser = Auth::user();
        if ($authUser && method_exists($authUser, 'hasPermission')) {
            if (!$authUser->hasPermission('gerer_roles') && !$authUser->isAssociationAdmin() && !$authUser->isSuperAdmin()) {
                abort(403, 'Action non autorisée.');
            }
        }

        if ($authUser && $authUser->association_id !== null && $user->association_id !== $authUser->association_id) {
            abort(403);
        }

        $validated = $request->validate([
            'role_id'   => 'required|exists:roles,id',
            'statut_id' => 'nullable|exists:statuts_users,id',
        ]);

        $role = Role::findOrFail($validated['role_id']);
        $ancienRole = $user->role;

        $user->update([
            'role_id'   => $role->id,
            'role'      => $role->nom,
            'statut_id' => $validated['statut_id'] ?? $user->statut_id,
        ]);

        AuditLog::create([
            'association_id'    => $authUser?->association_id ?? $user->association_id,
            'user_id'           => $authUser?->id,
            'action'            => 'attribution_role_utilisateur',
            'model_type'        => 'Users',
            'model_id'          => $user->id,
            'anciennes_valeurs' => ['role' => $ancienRole],
            'nouvelles_valeurs' => ['role' => $role->nom, 'role_id' => $role->id],
            'ip_address'        => $request->ip(),
        ]);

        return back()->with('success', "Rôle « {$role->nom} » attribué à {$user->name}.");
    }

    /**
     * Connexion multi-portails (Super Admin, Gestionnaires/Admins d'association, Membres)
     */
    public function login(Request $request)
    {
        $data = $request->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ]);

        // 1. Essayer d'abord la connexion Utilisateur / Super Admin / Gestionnaire (guard 'web')
        if (Auth::guard('web')->attempt(['email' => $data['email'], 'password' => $data['password']])) {
            Auth::guard('member')->logout();
            $request->session()->regenerate();
            $authUser = Auth::guard('web')->user();

            // Vérifier si l'association est suspendue
            if ($authUser->association && $authUser->association->statut === 'suspendue') {
                Auth::guard('web')->logout();
                return response()->json([
                    'message' => 'L\'accès pour cette association est temporairement suspendu. Veuillez contacter l\'administration.'
                ], 403);
            }

            $authUser->update(['last_login_at' => now()]);

            // Déterminer la redirection
            $redirect = '/dashboard';
            if ($authUser->isSuperAdmin()) {
                $redirect = '/super-admin/dashboard';
            } elseif ($authUser->force_password_change) {
                $redirect = '/mot-de-passe-obligatoire';
            }

            // Audit log connexion
            AuditLog::create([
                'association_id' => $authUser->association_id,
                'user_id'        => $authUser->id,
                'action'         => 'connexion_utilisateur',
                'ip_address'     => $request->ip(),
            ]);

            return response()->json([
                'message'               => 'connexion reussi',
                'user'                  => $authUser,
                'user_type'             => $authUser->isSuperAdmin() ? 'super_admin' : 'association_user',
                'force_password_change' => (bool) $authUser->force_password_change,
                'redirect'              => $redirect,
            ]);
        }

        // 2. Si échec, essayer la connexion Membre (guard 'member')
        if (Auth::guard('member')->attempt(['login' => $data['email'], 'password' => $data['password']])) {
            Auth::guard('web')->logout();
            $request->session()->regenerate();
            $memberAccount = Auth::guard('member')->user();
            $member = $memberAccount->member;

            // Vérifier si l'association du membre est suspendue
            if ($member && $member->association && $member->association->statut === 'suspendue') {
                Auth::guard('member')->logout();
                return response()->json([
                    'message' => 'L\'accès pour votre association est temporairement suspendu.'
                ], 403);
            }

            $redirect = $memberAccount->force_password_change ? '/mot-de-passe-obligatoire' : '/membre/dashboard';

            return response()->json([
                'message'               => 'connexion reussi',
                'user'                  => [
                    'id'    => $memberAccount->id,
                    'name'  => $member ? "{$member->prenom} {$member->nom}" : $memberAccount->login,
                    'email' => $memberAccount->login,
                    'role'  => 'membre',
                ],
                'user_type'             => 'membre',
                'force_password_change' => (bool) $memberAccount->force_password_change,
                'redirect'              => $redirect,
            ]);
        }

        return response()->json([
            'message' => 'Identifiants incorrects. Veuillez vérifier votre adresse email et votre mot de passe.'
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
            'message'  => 'deconnexion reussi',
            'redirect' => '/login'
        ]);
    }

    /**
     * Modification du mot de passe
     */
    public function update(Request $request, Users $user)
    {
        $data = $request->validate([
            'email'    => 'required|email|exists:users,email',
            'password' => 'required|min:8'
        ]);

        $user = Users::where('email', $data['email'])->firstOrFail();
        $user->update([
            'password' => Hash::make($data['password'])
        ]);

        return response()->json([
            'id'       => $user->id,
            'message'  => 'mot de passe modifié avec succès',
            'password' => $data['password']
        ]);
    }

    /**
     * Modification du profil utilisateur connecté
     */
    public function updateall(Request $request, Users $user)
    {
        $authUser = Auth::user();
        if (!$authUser || ($authUser->id !== $user->id && $authUser->role !== 'administrateur' && !$authUser->isAssociationAdmin())) {
            abort(403, 'Action non autorisée.');
        }

        $data = $request->validate([
            'name'         => 'required|string',
            'email'        => 'required|email|unique:users,email,' . $user->id,
            'password'     => 'nullable|string|min:8',
            'old_password' => 'nullable|string',
        ]);

        $updateData = [
            'name'  => $data['name'],
            'email' => $data['email'],
        ];

        if (!empty($data['password'])) {
            if (empty($data['old_password']) || !Hash::check($data['old_password'], $user->password)) {
                return back()->withErrors(['old_password' => 'L\'ancien mot de passe est obligatoire et doit être correct pour changer de mot de passe.']);
            }
            $updateData['password'] = Hash::make($data['password']);
        }

        $user->update($updateData);

        return back()->with('success', 'Profil mis à jour avec succès.');
    }
}
