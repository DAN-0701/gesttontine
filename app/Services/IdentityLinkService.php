<?php

namespace App\Services;

use App\Models\Users;
use App\Notifications\IdentityConfirmationNotification;
use App\Support\LoginIdentity;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\MemberAccount;
use Modules\Association\Models\Role;
use Modules\Members\Models\members as Member;

/**
 * Rattachement volontaire, regroupement de comptes et protection de l'email
 * de connexion. Aucun de ces mécanismes ne permet de prendre le contrôle d'un
 * compte tiers : vérification d'identité, MFA, code à usage unique et même
 * identité email sont exigés.
 */
class IdentityLinkService
{
    public function __construct(
        private readonly ActiveMemberResolver $members,
    ) {}

    /**
     * Génère un code cryptographiquement sûr, affiché une seule fois au
     * titulaire. Seul le hash est conservé en base.
     */
    public function issueCode(LoginIdentity $identity): string
    {
        $this->revokeCode($identity);

        $code = strtoupper(Str::random(12));
        DB::table('login_link_codes')->insert([
            'account_type' => $identity->type,
            'account_id' => $identity->id,
            'code_hash' => $this->hashToken($code),
            'expires_at' => now()->addMinutes(
                app(PlatformSecuritySettingsService::class)->duree('rattachement_code_ttl_minutes')
            ),
            'attempts' => 0,
            'max_attempts' => max(1, (int) config('rattachement.code_max_attempts', 5)),
            'created_by' => $identity->type === LoginIdentity::TYPE_USER ? $identity->id : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->audit($identity, 'generation_code_rattachement');

        return $code;
    }

    public function revokeCode(LoginIdentity $identity): void
    {
        DB::table('login_link_codes')
            ->where('account_type', $identity->type)
            ->where('account_id', $identity->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @return array{expires_at: string, attempts: int, max_attempts: int}|null
     */
    public function activeCodeInfo(LoginIdentity $identity): ?array
    {
        $code = DB::table('login_link_codes')
            ->where('account_type', $identity->type)
            ->where('account_id', $identity->id)
            ->whereNull('used_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->orderByDesc('id')
            ->first();

        return $code ? [
            'expires_at' => (string) $code->expires_at,
            'attempts' => (int) $code->attempts,
            'max_attempts' => (int) $code->max_attempts,
        ] : null;
    }

    /**
     * Rattache volontairement une fiche membre « en attente » au compte du
     * titulaire, après vérification du code, du mot de passe, de la MFA et de
     * l'identité email.
     */
    public function redeemCode(
        Request $request,
        LoginIdentity $identity,
        string $code,
        int $memberId,
        string $currentPassword,
    ): Member {
        $this->assertMfaVerified($request, $identity);
        $this->assertPassword($identity, $currentPassword);
        $this->assertNotBruteForcing($identity);

        $normalized = strtoupper(trim(preg_replace('/[\s-]+/', '', $code) ?? ''));
        $codeRow = $normalized !== ''
            ? DB::table('login_link_codes')->where('code_hash', $this->hashToken($normalized))->first()
            : null;

        if (! $codeRow
            || $codeRow->account_type !== $identity->type
            || (int) $codeRow->account_id !== $identity->id
        ) {
            $this->registerFailedAttempt($identity, null);
            throw ValidationException::withMessages(['code' => 'Code de rattachement invalide ou expiré.']);
        }

        if ($codeRow->used_at || $codeRow->revoked_at
            || now()->parse($codeRow->expires_at)->isPast()
            || (int) $codeRow->attempts >= (int) $codeRow->max_attempts
        ) {
            $this->registerFailedAttempt($identity, (int) $codeRow->id);
            throw ValidationException::withMessages(['code' => 'Code de rattachement invalide ou expiré.']);
        }

        $member = Member::withoutGlobalScopes()->find($memberId);
        if (! $member || ! (bool) $member->en_attente_rattachement) {
            $this->registerFailedAttempt($identity, (int) $codeRow->id);
            throw ValidationException::withMessages(['code' => 'Cette adhésion n’est pas en attente de rattachement.']);
        }

        // Le code n'est jamais suffisant pour prendre un autre compte :
        // l'email de la fiche doit correspondre à l'identité du titulaire.
        if (strtolower(trim((string) $member->email)) !== $identity->login()) {
            $this->registerFailedAttempt($identity, (int) $codeRow->id);
            throw ValidationException::withMessages(['code' => 'Cette adhésion appartient à une autre adresse e-mail.']);
        }

        $linkColumn = $identity->type === LoginIdentity::TYPE_MEMBER_ACCOUNT
            ? 'member_account_id'
            : 'user_id';
        $existing = DB::table('member_account_members')
            ->where($linkColumn, $identity->id)
            ->where('member_id', $memberId)
            ->first();

        if ($existing) {
            throw ValidationException::withMessages(['code' => 'Cette fiche est déjà rattachée à votre compte.']);
        }

        return DB::transaction(function () use ($identity, $codeRow, $member): Member {
            // Préserver la fiche membre d'origine (1re association) dans
            // member_account_members si le compte avait été créé avant
            // l'insertion systématique du pivot : sinon le fallback historique
            // de ActiveMemberResolver ne s'applique plus dès qu'une 2e liaison existe.
            if ($identity->type === LoginIdentity::TYPE_MEMBER_ACCOUNT) {
                $originalMemberId = DB::table('member_accounts')
                    ->where('id', $identity->id)
                    ->value('member_id');
                if ($originalMemberId) {
                    $this->members->link((int) $originalMemberId, $identity);
                }
            }

            $this->members->link($member->id, $identity);
            $member->forceFill(['en_attente_rattachement' => false])->save();

            DB::table('login_link_codes')
                ->where('id', $codeRow->id)
                ->update(['used_at' => now(), 'attempts' => (int) $codeRow->attempts + 1, 'updated_at' => now()]);

            Cache::forget($this->attemptKey($identity));
            $this->audit($identity, 'rattachement_volontaire_association', 'members', (int) $member->id, (int) $member->association_id);

            return $member;
        });
    }

    /**
     * Fiches « en attente de rattachement » correspondant à l'email du compte
     * connecté (jamais celles d'un autre email).
     *
     * @return Collection<int, Member>
     */
    public function pendingMembersFor(LoginIdentity $identity): Collection
    {
        return Member::withoutGlobalScopes()
            ->where('en_attente_rattachement', true)
            ->whereRaw('LOWER(TRIM(email)) = ?', [$identity->login()])
            ->orderBy('id')
            ->get();
    }

    /**
     * Démarre un regroupement volontaire : vérifie le mot de passe du compte
     * initié, celui du second compte, la MFA et envoie un lien de confirmation
     * à l'adresse du second compte.
     *
     * @return array{token: string, kept: LoginIdentity, discarded: LoginIdentity}
     */
    public function startMerge(
        Request $request,
        LoginIdentity $identity,
        string $otherEmail,
        string $otherPassword,
        string $currentPassword,
        string $keep,
    ): array {
        abort_unless(in_array($keep, ['current', 'other'], true), 422, 'Choix du compte conservé invalide.');
        $this->assertMfaVerified($request, $identity);
        $this->assertPassword($identity, $currentPassword);

        $otherEmail = strtolower(trim($otherEmail));
        $other = $this->findIdentityByLogin($otherEmail);
        abort_if($other === null, 422, 'Aucun compte correspondant à cette adresse e-mail.');
        abort_if($other->type !== $identity->type || $other->id === $identity->id, 422, 'Regroupement impossible entre ces comptes.');
        abort_if(! $other->isActive(), 422, 'Le second compte n’est pas actif.');
        abort_if(! Hash::check($otherPassword, (string) $other->model->password), 422, 'Identifiants du second compte incorrects.');
        abort_if($this->isProtectedAccount($identity) || $this->isProtectedAccount($other), 403, 'Ce compte ne peut pas être regroupé.');

        $kept = $keep === 'current' ? $identity : $other;
        $discarded = $keep === 'current' ? $other : $identity;

        $token = bin2hex(random_bytes(32));
        DB::table('login_account_merges')->insert([
            'source_type' => $discarded->type,
            'source_id' => $discarded->id,
            'target_type' => $kept->type,
            'target_id' => $kept->id,
            'token_hash' => $this->hashToken($token),
            'expires_at' => now()->addMinutes(
                app(PlatformSecuritySettingsService::class)->duree('rattachement_confirmation_ttl_minutes')
            ),
            'statut' => 'en_attente',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $confirmUrl = route('identite.merge.confirm', ['token' => $token]);
        Notification::route('mail', $otherEmail)->notify(new IdentityConfirmationNotification(
            'Confirmez le regroupement de vos deux comptes - Tontine',
            'Un regroupement volontaire de deux comptes a été demandé. Le compte conservé conservera son adresse e-mail, son mot de passe et sa double authentification.',
            $confirmUrl,
            'Confirmer le regroupement',
        ));

        return ['token' => $token, 'kept' => $kept, 'discarded' => $discarded];
    }

    /**
     * Exécute le regroupement après confirmation par le lien envoyé au second
     * compte. Transfert les rattachements, désactive le compte secondaire,
     * révoque ses sessions et jetons, et conserve tous les historiques.
     *
     * @return array{transferred: int, conflicts: int}
     */
    public function confirmMerge(string $token, Request $request): array
    {
        $row = DB::table('login_account_merges')->where('token_hash', $this->hashToken($token))->first();
        abort_unless($row && $row->statut === 'en_attente' && ! now()->parse($row->expires_at)->isPast(), 404, 'Demande de regroupement invalide ou expirée.');

        $kept = $this->identityFromRow($row->target_type, (int) $row->target_id);
        $discarded = $this->identityFromRow($row->source_type, (int) $row->source_id);
        abort_unless($kept && $discarded, 404);
        abort_if($this->isProtectedAccount($kept) || $this->isProtectedAccount($discarded), 403);
        abort_if(! $kept->isActive() || ! $discarded->isActive(), 422, 'Un des comptes n’est plus actif.');

        return DB::transaction(function () use ($row, $kept, $discarded, $request): array {
            $fresh = DB::table('login_account_merges')->where('id', $row->id)->lockForUpdate()->first();
            abort_if(! $fresh || $fresh->statut !== 'en_attente', 409, 'Ce regroupement a déjà été traité.');

            [$transferred, $conflicts] = $this->transferLinks($discarded, $kept);

            $now = now();
            $this->deactivateAccount($discarded, $kept, $request, $now);

            DB::table('login_account_merges')
                ->where('id', $row->id)
                ->update([
                    'source_confirmed_at' => $now,
                    'target_confirmed_at' => $now,
                    'statut' => 'effectue',
                    'updated_at' => $now,
                ]);

            $this->audit($kept, 'regroupement_comptes', $discarded->type, $discarded->id);

            return ['transferred' => $transferred, 'conflicts' => $conflicts];
        });
    }

    /**
     * @return array{transferred: int, conflicts: int}
     */
    private function transferLinks(LoginIdentity $discarded, LoginIdentity $kept): array
    {
        $transferred = 0;
        $conflicts = 0;

        $discardedColumn = $discarded->type === LoginIdentity::TYPE_MEMBER_ACCOUNT
            ? 'member_account_id'
            : 'user_id';
        $keptColumn = $kept->type === LoginIdentity::TYPE_MEMBER_ACCOUNT
            ? 'member_account_id'
            : 'user_id';

        $links = DB::table('member_account_members')
            ->where($discardedColumn, $discarded->id)
            ->where('actif', true)
            ->get();

        foreach ($links as $link) {
            $already = DB::table('member_account_members')
                ->where($keptColumn, $kept->id)
                ->where('member_id', $link->member_id)
                ->exists();

            if ($already) {
                $conflicts++;
                DB::table('member_account_members')->where('id', $link->id)->update(['actif' => false, 'updated_at' => now()]);

                continue;
            }

            $update = [
                $keptColumn => $kept->id,
                'actif' => true,
                'updated_at' => now(),
            ];
            if ($discardedColumn !== $keptColumn) {
                $update[$discardedColumn] = null;
            }
            DB::table('member_account_members')->where('id', $link->id)->update($update);
            $transferred++;
        }

        if ($discarded->type === LoginIdentity::TYPE_USER && $kept->type === LoginIdentity::TYPE_USER) {
            $memberships = DB::table('user_association_memberships')->where('user_id', $discarded->id)->get();
            foreach ($memberships as $membership) {
                $already = DB::table('user_association_memberships')
                    ->where('user_id', $kept->id)
                    ->where('association_id', $membership->association_id)
                    ->exists();

                if ($already) {
                    $conflicts++;

                    continue;
                }

                DB::table('user_association_memberships')
                    ->where('id', $membership->id)
                    ->update(['user_id' => $kept->id, 'updated_at' => now()]);
                $transferred++;
            }
        }

        return [$transferred, $conflicts];
    }

    private function deactivateAccount(LoginIdentity $discarded, LoginIdentity $kept, Request $request, $now): void
    {
        $table = $discarded->type === LoginIdentity::TYPE_USER ? 'users' : 'member_accounts';
        DB::table($table)->where('id', $discarded->id)->update([
            'actif' => false,
            'deactivated_at' => $now,
            'merged_into_id' => $kept->id,
            'updated_at' => $now,
        ]);

        // Révocation des sessions et jetons d'accès du compte désactivé.
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $discarded->id)->delete();
        }
        if (Schema::hasTable('personal_access_tokens')) {
            DB::table('personal_access_tokens')
                ->where('tokenable_type', $discarded->type === LoginIdentity::TYPE_USER ? Users::class : MemberAccount::class)
                ->where('tokenable_id', $discarded->id)
                ->delete();
        }

        if ($request->hasSession()
            && (int) $request->session()->get('auth.id') === $discarded->id
            && $request->session()->get('auth.guard') === $discarded->guard()
        ) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }
    }

    /**
     * Changement d'email de connexion : vérification du mot de passe actuel +
     * MFA, unicité, puis confirmation via lien envoyé au NOUVEL email.
     */
    public function startEmailChange(Request $request, LoginIdentity $identity, string $newEmail, string $currentPassword): string
    {
        $this->assertMfaVerified($request, $identity);
        $this->assertPassword($identity, $currentPassword);

        $newEmail = strtolower(trim($newEmail));
        abort_if(! filter_var($newEmail, FILTER_VALIDATE_EMAIL), 422, 'Adresse e-mail invalide.');
        abort_if($newEmail === $identity->login(), 422, 'Cette adresse est déjà votre adresse de connexion.');
        abort_if(
            DB::table('users')->whereRaw('LOWER(email) = ?', [$newEmail])->exists()
                || DB::table('member_accounts')->whereRaw('LOWER(login) = ?', [$newEmail])->exists(),
            422,
            'Cette adresse e-mail est déjà utilisée par un compte.'
        );

        $token = bin2hex(random_bytes(32));
        DB::table('login_email_changes')->insert([
            'account_type' => $identity->type,
            'account_id' => $identity->id,
            'new_email' => $newEmail,
            'token_hash' => $this->hashToken($token),
            'expires_at' => now()->addMinutes(
                app(PlatformSecuritySettingsService::class)->duree('rattachement_confirmation_ttl_minutes')
            ),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Notification::route('mail', $newEmail)->notify(new IdentityConfirmationNotification(
            'Confirmez votre nouvelle adresse de connexion - Tontine',
            'Confirmez cette adresse pour l’associer à votre compte de connexion.',
            route('identite.email.confirm', ['token' => $token]),
            'Confirmer l’adresse e-mail',
        ));

        $this->audit($identity, 'demande_changement_email_connexion');

        return $token;
    }

    public function confirmEmailChange(string $token, Request $request): void
    {
        $row = DB::table('login_email_changes')->where('token_hash', $this->hashToken($token))->first();
        abort_unless($row && $row->confirmed_at === null && ! now()->parse($row->expires_at)->isPast(), 404, 'Demande invalide ou expirée.');

        DB::transaction(function () use ($row, $request): void {
            $fresh = DB::table('login_email_changes')->where('id', $row->id)->lockForUpdate()->first();
            abort_if(! $fresh || $fresh->confirmed_at !== null, 409, 'Cette demande a déjà été confirmée.');

            $newEmail = (string) $fresh->new_email;
            abort_if(
                DB::table('users')->whereRaw('LOWER(email) = ?', [$newEmail])->exists()
                    || DB::table('member_accounts')->whereRaw('LOWER(login) = ?', [$newEmail])->exists(),
                409,
                'Cette adresse e-mail est désormais utilisée par un autre compte.'
            );

            $table = $fresh->account_type === LoginIdentity::TYPE_USER ? 'users' : 'member_accounts';
            $column = $fresh->account_type === LoginIdentity::TYPE_USER ? 'email' : 'login';
            DB::table($table)->where('id', $fresh->account_id)->update([
                $column => $newEmail,
                'updated_at' => now(),
            ]);

            DB::table('login_email_changes')
                ->where('id', $fresh->id)
                ->update(['confirmed_at' => now(), 'updated_at' => now()]);

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $fresh->account_id)->delete();
            }

            $identity = $this->identityFromRow($fresh->account_type, (int) $fresh->account_id);
            if ($identity) {
                Notification::route('mail', $newEmail)->notify(new IdentityConfirmationNotification(
                    'Adresse de connexion modifiée - Tontine',
                    'Votre adresse de connexion a été modifiée avec succès.',
                    route('login'),
                    'Se connecter',
                ));
                $this->audit($identity, 'confirmation_changement_email_connexion');
            }

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }
        });
    }

    public function findIdentityByLogin(string $email): ?LoginIdentity
    {
        $email = strtolower(trim($email));
        $user = DB::table('users')->whereRaw('LOWER(email) = ?', [$email])->first();
        if ($user) {
            return LoginIdentity::fromUser(Users::withoutGlobalScopes()->findOrFail($user->id));
        }

        $account = DB::table('member_accounts')->whereRaw('LOWER(login) = ?', [$email])->first();

        return $account
            ? LoginIdentity::fromMemberAccount(MemberAccount::findOrFail($account->id))
            : null;
    }

    private function identityFromRow(string $type, int $id): ?LoginIdentity
    {
        if ($type === LoginIdentity::TYPE_USER) {
            $user = Users::withoutGlobalScopes()->find($id);

            return $user ? LoginIdentity::fromUser($user) : null;
        }

        $account = MemberAccount::find($id);

        return $account ? LoginIdentity::fromMemberAccount($account) : null;
    }

    private function isProtectedAccount(LoginIdentity $identity): bool
    {
        if ($identity->type !== LoginIdentity::TYPE_USER) {
            return false;
        }

        /** @var Users $user */
        $user = $identity->model;
        if ($user->isSuperAdmin() || $user->isPlatformAdmin()) {
            return true;
        }

        $roleId = $user->role_id;
        if ($roleId) {
            $nom = Role::withoutGlobalScopes()->where('id', $roleId)->value('nom');
            if (in_array(strtolower((string) $nom), ['super_admin', 'platform_admin'], true)) {
                return true;
            }
        }

        return false;
    }

    private function assertMfaVerified(Request $request, LoginIdentity $identity): void
    {
        if (! $identity->requiresMfa()) {
            return;
        }

        abort_unless(
            (int) $request->session()->get('mfa.verified.'.$identity->guard()) === $identity->id,
            403,
            'Confirmation MFA requise pour cette opération.'
        );
    }

    private function assertPassword(LoginIdentity $identity, string $password): void
    {
        abort_unless(
            $password !== '' && Hash::check($password, (string) $identity->model->password),
            403,
            'Votre mot de passe actuel est requis et doit être correct.'
        );
    }

    private function assertNotBruteForcing(LoginIdentity $identity): void
    {
        abort_if((int) Cache::get($this->attemptKey($identity), 0) >= 10, 429, 'Trop de tentatives. Réessayez dans quelques minutes.');
    }

    private function registerFailedAttempt(LoginIdentity $identity, ?int $codeId): void
    {
        $key = $this->attemptKey($identity);
        Cache::put($key, (int) Cache::get($key, 0) + 1, now()->addMinutes(10));

        if ($codeId !== null) {
            DB::table('login_link_codes')->where('id', $codeId)->increment('attempts');
            $row = DB::table('login_link_codes')->where('id', $codeId)->first();
            if ($row && (int) $row->attempts >= (int) $row->max_attempts) {
                DB::table('login_link_codes')->where('id', $codeId)->update(['revoked_at' => now()]);
            }
        }
    }

    private function attemptKey(LoginIdentity $identity): string
    {
        return 'link_attempts:'.$identity->type.':'.$identity->id;
    }

    private function hashToken(string $value): string
    {
        return hash('sha256', $value);
    }

    private function audit(LoginIdentity $identity, string $action, ?string $modelType = null, ?int $modelId = null, ?int $associationId = null): void
    {
        AuditLog::create([
            'association_id' => $associationId ?? ($identity->type === LoginIdentity::TYPE_USER
                ? ($identity->model->effectiveAssociationId() ?? null)
                : null),
            'user_id' => $identity->type === LoginIdentity::TYPE_USER ? $identity->id : null,
            'action' => $action,
            'model_type' => $modelType,
            'model_id' => $modelId,
            'ip_address' => request()->ip(),
        ]);
    }
}
