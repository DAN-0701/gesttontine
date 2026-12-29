<?php

namespace App\Services;

use App\Models\Users;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\Association;
use Modules\Association\Models\AuditLog;

/**
 * Résolution et bascule des espaces (association + gestion/membre) pour une
 * identité de connexion unique. Toute bascule revalide le rattachement, le
 * statut, l'association active, la fiche membre active et les permissions.
 */
class IdentitySpaceService
{
    public const SESSION_SPACE = 'active_space';

    public const SESSION_ASSOCIATION = 'active_association_id';

    public function __construct(
        private readonly ActiveMemberResolver $members,
        private readonly AssociationSubscriptionAccessService $subscriptions,
    ) {}

    /**
     * @return Collection<int, array{association_id: int, association_nom: string, association_statut: string, space: string, label: string, href: string}>
     */
    public function spaces(LoginIdentity $identity): Collection
    {
        $associationIds = $this->allowedAssociationIds($identity);
        if ($associationIds->isEmpty()) {
            return collect();
        }

        $associations = Association::withoutGlobalScopes()
            ->whereIn('id', $associationIds)
            ->orderBy('nom')
            ->get(['id', 'nom', 'statut'])
            ->keyBy('id');

        $spaces = collect();

        foreach ($associations as $association) {
            $associationId = (int) $association->id;

            if ($identity->type === LoginIdentity::TYPE_USER) {
                /** @var Users $user */
                $user = $identity->model;
                if ($this->canManage($identity, $associationId)) {
                    $spaces->push([
                        'association_id' => $associationId,
                        'association_nom' => $association->nom,
                        'association_statut' => (string) $association->statut,
                        'space' => 'gestion',
                        'label' => 'Gestion',
                        'href' => $this->spaceHref('gestion', $associationId, $user),
                    ]);
                }
            }

            if (! $this->subscriptions->isExpired($association)
                && $this->members->resolve($identity, $associationId) !== null
            ) {
                $spaces->push([
                    'association_id' => $associationId,
                    'association_nom' => $association->nom,
                    'association_statut' => (string) $association->statut,
                    'space' => 'membre',
                    'label' => 'Membre participant',
                    'href' => '/membre/dashboard',
                ]);
            }
        }

        return $spaces->values();
    }

    /**
     * @return Collection<int, int>
     */
    public function allowedAssociationIds(LoginIdentity $identity): Collection
    {
        if ($identity->type === LoginIdentity::TYPE_USER) {
            /** @var Users $user */
            $user = $identity->model;
            if (! $this->isGloballyAllowed($user)) {
                return collect();
            }
        } elseif (! $identity->isActive()) {
            return collect();
        }

        $ids = collect();

        if ($identity->type === LoginIdentity::TYPE_USER) {
            /** @var Users $user */
            $user = $identity->model;
            if ($user->isSuperAdmin()) {
                return Association::query()->orderBy('nom')->pluck('id')->map(fn ($id) => (int) $id);
            }
            if ($user->association_id !== null) {
                $ids->push((int) $user->association_id);
            }
            if (DB::table('user_association_memberships')->where('user_id', $user->id)->where('actif', true)->exists()) {
                foreach (DB::table('user_association_memberships')
                    ->where('user_id', $user->id)
                    ->where('actif', true)
                    ->pluck('association_id') as $associationId
                ) {
                    $ids->push((int) $associationId);
                }
            }
        }

        foreach ($this->members->availableMembers($identity) as $member) {
            if ($member->association_id !== null) {
                $ids->push((int) $member->association_id);
            }
        }

        return $ids->unique()->values();
    }

    public function canManage(LoginIdentity $identity, int $associationId): bool
    {
        if ($identity->type !== LoginIdentity::TYPE_USER) {
            return false;
        }

        /** @var Users $user */
        $user = $identity->model;
        if (! $this->isGloballyAllowed($user)) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $association = Association::find($associationId);
        if (! $association || $association->statut === 'suspendue'
            || $this->subscriptions->isExpired($association)
        ) {
            return false;
        }

        $membership = $this->managementMembership($user, $associationId);
        if ($membership === null || ! (bool) $membership->actif) {
            return false;
        }

        $statutId = $membership->statut_id !== null
            ? (int) $membership->statut_id
            : ($user->statut_id !== null ? (int) $user->statut_id : null);

        if ($statutId !== null) {
            $status = DB::table('statuts_users')->where('id', $statutId)->value('code_statut');
            $code = $status !== null ? AccountStatus::normalize((string) $status) : null;
            $statusAllowed = $code === AccountStatus::ACTIF || (
                $code === AccountStatus::EN_ATTENTE
                && ($user->last_login_at === null || (bool) $user->force_password_change)
            );

            if (! $statusAllowed) {
                return false;
            }
        }

        if ($membership->role_id !== null) {
            $role = DB::table('roles')->where('id', $membership->role_id)->first();
            if (! $role || ! (bool) $role->statut || ($role->deleted_at ?? null) !== null || strtolower((string) $role->nom) === 'platform_admin') {
                return false;
            }

            return ! $this->isRoleDisabledForAssociation($associationId, (int) $role->id);
        }

        return ! $user->isPlatformAdmin();
    }

    /**
     * Statut global du compte utilisateur (colonne users.statut_id), indépendant
     * du statut local porté par un rattachement d'association secondaire.
     */
    private function isGloballyAllowed(Users $user): bool
    {
        if ($user->deactivated_at !== null || $user->merged_into_id !== null) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $statutId = $user->getRawOriginal('statut_id') ?? $user->statut_id;
        $status = $statutId !== null
            ? DB::table('statuts_users')->where('id', $statutId)->value('code_statut')
            : null;
        $code = $status !== null ? AccountStatus::normalize((string) $status) : AccountStatus::ACTIF;

        if ($code === AccountStatus::ACTIF) {
            return true;
        }

        return $code === AccountStatus::EN_ATTENTE
            && ($user->last_login_at === null || (bool) $user->force_password_change);
    }

    private function isRoleDisabledForAssociation(int $associationId, int $roleId): bool
    {
        $globalRole = DB::table('roles')->where('id', $roleId)->value('association_id');
        if ($globalRole !== null) {
            return false;
        }

        $actif = DB::table('association_role_settings')
            ->where('association_id', $associationId)
            ->where('role_id', $roleId)
            ->value('actif');

        return $actif !== null && ! (bool) $actif;
    }

    private function managementMembership(Users $user, int $associationId): ?object
    {
        $membership = DB::table('user_association_memberships')
            ->where('user_id', $user->id)
            ->where('association_id', $associationId)
            ->first();

        if ($membership) {
            return $membership;
        }

        if ((int) $user->association_id === $associationId) {
            return (object) [
                'actif' => true,
                'role_id' => $user->role_id,
                'statut_id' => $user->statut_id,
            ];
        }

        return null;
    }

    /**
     * Redirection après connexion : accès direct si un seul espace, sinon page
     * de sélection (sans déconnexion).
     */
    public function postLoginRedirect(Request $request, LoginIdentity $identity): string
    {
        $this->clear($request);

        if ($identity->type === LoginIdentity::TYPE_USER && $identity->model->isSuperAdmin()) {
            return '/super-admin/dashboard';
        }

        $spaces = $this->spaces($identity);

        if ($spaces->count() > 1) {
            $request->session()->flash('identity.prompt_select_modal', true);

            return '/mes-associations';
        }

        if ($spaces->isEmpty()) {
            return $identity->type === LoginIdentity::TYPE_USER ? '/dashboard' : '/membre/dashboard';
        }

        $space = $spaces->first();
        $this->apply($request, $identity, (int) $space['association_id'], (string) $space['space']);

        return (string) $space['href'];
    }

    /**
     * Valide et applique une bascule d'association / d'espace.
     *
     * @return array{association_id: int, space: string, href: string}
     */
    public function switchTo(Request $request, LoginIdentity $identity, int $associationId, string $space): array
    {
        abort_unless(in_array($space, ['gestion', 'membre'], true), 422, 'Espace invalide.');

        $allowed = $this->spaces($identity)
            ->first(fn (array $s) => $s['association_id'] === $associationId && $s['space'] === $space);

        abort_if($allowed === null, 403, 'Cet espace n’est pas rattaché, actif ou autorisé pour votre compte.');

        $this->apply($request, $identity, $associationId, $space);

        AuditLog::create([
            'association_id' => $associationId,
            'user_id' => $identity->type === LoginIdentity::TYPE_USER ? $identity->id : null,
            'action' => 'changement_espace_association',
            'model_type' => $space === 'membre' ? 'members' : 'users',
            'model_id' => $space === 'membre'
                ? $this->members->resolve($identity, $associationId)?->id
                : $identity->id,
            'ip_address' => $request->ip(),
        ]);

        return [
            'association_id' => $associationId,
            'space' => $space,
            'href' => (string) $allowed['href'],
        ];
    }

    public function apply(Request $request, LoginIdentity $identity, int $associationId, string $space): void
    {
        $session = $request->session();
        $session->put(self::SESSION_ASSOCIATION, $associationId);
        $session->put(self::SESSION_SPACE, $space);

        if ($space === 'membre') {
            $this->members->select($identity, $associationId);
        } else {
            $this->members->clear();
        }
    }

    public function clear(Request $request): void
    {
        $session = $request->session();
        $session->forget([self::SESSION_ASSOCIATION, self::SESSION_SPACE]);
        $this->members->clear();
    }

    public function validateActiveContext(Request $request, LoginIdentity $identity): void
    {
        if (! $request->hasSession()) {
            return;
        }

        $associationId = $request->session()->get(self::SESSION_ASSOCIATION);
        $space = $request->session()->get(self::SESSION_SPACE);

        if ($associationId === null) {
            return;
        }

        $isPlatformOperator = $identity->type === LoginIdentity::TYPE_USER && (
            $identity->model->isSuperAdmin()
            || ($identity->model->isPlatformAdmin() && (
                $identity->model->hasPermission('administrer_associations_plateforme')
                || $identity->model->hasPermission('gerer_associations_plateforme')
            ))
        );

        if ($isPlatformOperator
            && ($space === null || $space === 'gestion')
            && Association::find((int) $associationId) !== null
        ) {
            return;
        }

        $valid = $this->spaces($identity)
            ->contains(fn (array $s) => $s['association_id'] === (int) $associationId
                && ($space === null || $s['space'] === $space));

        if (! $valid) {
            $this->clear($request);
        }
    }

    private function spaceHref(string $space, int $associationId, Users $user): string
    {
        if ($space !== 'gestion') {
            return '/membre/dashboard';
        }

        if ($user->isSuperAdmin()) {
            return '/super-admin/administration-association';
        }

        if (! app()->bound('session') || ! request()->hasSession()) {
            return $user->homePath() ?: '/dashboard';
        }

        $session = request()->session();
        $keys = [self::SESSION_ASSOCIATION, self::SESSION_SPACE, ActiveMemberResolver::SESSION_KEY];
        $saved = [];
        foreach ($keys as $key) {
            $saved[$key] = ['exists' => $session->has($key), 'value' => $session->get($key)];
        }

        try {
            $session->put(self::SESSION_ASSOCIATION, $associationId);
            $session->put(self::SESSION_SPACE, 'gestion');
            $session->forget(ActiveMemberResolver::SESSION_KEY);

            return $user->homePath() ?: '/dashboard';
        } finally {
            foreach ($saved as $key => $state) {
                if ($state['exists']) {
                    $session->put($key, $state['value']);
                } else {
                    $session->forget($key);
                }
            }
        }
    }
}
