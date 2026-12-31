<?php

namespace App\Http\Controllers;

use App\Models\MfaLoginChallenge;
use App\Models\Users;
use App\Services\IdentitySpaceService;
use App\Services\MfaChallengeService;
use App\Services\PlatformSecuritySettingsService;
use App\Support\AccountStatus;
use App\Support\AssociationSubscriptionReturn;
use App\Support\LoginIdentity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Modules\Abonnement\Services\AssociationSubscriptionAccessService;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\MemberAccount;

class AccountSecurityController extends Controller
{
    public function challenge(Request $request, MfaChallengeService $mfa): InertiaResponse|RedirectResponse
    {
        $pending = $request->session()->get('mfa.pending');

        if (! is_array($pending)) {
            foreach (['web', 'member'] as $guard) {
                $account = Auth::guard($guard)->user();

                if ($account && $account->requiresMfa() && ! $account->force_password_change) {
                    $mfa->issue($account, $guard, $request);
                    Auth::guard($guard)->logout();
                    $request->session()->regenerate();
                    $pending = $request->session()->get('mfa.pending');
                    break;
                }
            }
        }

        if (! is_array($pending)) {
            return redirect()->route('login');
        }

        $challenge = $this->pendingChallenge($pending);
        if (! $challenge) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login')->withErrors([
                'email' => 'Cette demande de connexion n’est plus valide. Veuillez réessayer.',
            ]);
        }

        return Inertia::render('Auth/MfaChallenge', [
            'maskedEmail' => $pending['masked_email'] ?? '',
            'expiresInMinutes' => (int) ($pending['expires_in_minutes'] ?? app(PlatformSecuritySettingsService::class)->duree('mfa_challenge_ttl_minutes')),
            'isExpired' => $challenge->expires_at->isPast(),
        ]);
    }

    public function verifyCode(
        Request $request,
        AssociationSubscriptionAccessService $subscriptionAccess,
        PlatformSecuritySettingsService $securitySettings
    ): RedirectResponse {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending) || ! in_array($pending['guard'] ?? null, ['web', 'member'], true)) {
            return redirect()->route('login')->with('error', 'Session de vérification expirée. Veuillez vous reconnecter.');
        }

        $maxAttempts = $securitySettings->limite('mfa_verify_max_attempts');
        $limiterKey = 'mfa-verify:'.($pending['challenge_id'] ?? $request->session()->getId());
        if (RateLimiter::tooManyAttempts($limiterKey, $maxAttempts)) {
            return back()->withErrors([
                'code' => 'Trop de tentatives incorrectes. Veuillez demander un nouveau code ou réessayer plus tard.',
            ]);
        }

        $validated = $request->validate([
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ], [
            'code.required' => 'Veuillez saisir le code de vérification.',
            'code.regex' => 'Le code doit contenir exactement 6 chiffres.',
        ]);

        $code = trim($validated['code']);
        $account = null;
        $failureReason = null;

        DB::transaction(function () use ($pending, $code, $subscriptionAccess, &$account, &$failureReason) {
            $challenge = $this->pendingChallenge($pending, lock: true);
            if (! $challenge || $challenge->consumed_at || $challenge->decision === 'cancelled') {
                $failureReason = 'Ce code n’est plus valide. Demandez un nouveau code.';

                return;
            }

            if ($challenge->expires_at->isPast()) {
                $failureReason = 'Ce code a expiré. Cliquez sur « Renvoyer un nouveau code ».';

                return;
            }

            $candidate = $this->accountForPending($pending);
            if (! $candidate || ! $this->accountCanLogin($candidate, $subscriptionAccess)) {
                $failureReason = 'Ce compte ne peut pas être connecté actuellement.';

                return;
            }

            $hashMatches = ! empty($candidate->mfa_code_hash) && Hash::check($code, (string) $candidate->mfa_code_hash);
            $tokenMatches = hash_equals((string) $challenge->token_hash, hash('sha256', $code));

            if (! $hashMatches && ! $tokenMatches) {
                $failureReason = 'Code incorrect. Vérifiez l’e-mail reçu ou demandez un nouveau code.';

                return;
            }

            $challenge->forceFill([
                'decision' => 'approved',
                'decided_at' => now(),
                'consumed_at' => now(),
            ])->save();

            $candidate->forceFill([
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
            ])->save();

            $account = $candidate;
        });

        if (! $account) {
            RateLimiter::hit($limiterKey, 600);

            return back()->withErrors([
                'code' => $failureReason ?: 'Code invalide ou expiré.',
            ]);
        }

        RateLimiter::clear($limiterKey);

        $guard = $pending['guard'];
        Auth::guard($guard)->login($account);
        $request->session()->forget('mfa.pending');
        $request->session()->regenerate();
        $request->session()->put("mfa.verified.{$guard}", (int) $account->getAuthIdentifier());

        if ($account instanceof Users) {
            if ($account->isSuperAdmin()) {
                $request->session()->forget('active_association_id');
            }
            $account->update(['last_login_at' => now()]);
            AccountStatus::promotePendingUserToActive($account);

            AuditLog::create([
                'association_id' => $account->effectiveAssociationId(),
                'user_id' => $account->id,
                'action' => 'connexion_mfa_verifiee',
                'ip_address' => $request->ip(),
            ]);

            return redirect($this->userPostLoginRedirect($request, $account, $subscriptionAccess, consume: true));
        }

        return redirect(
            app(IdentitySpaceService::class)->postLoginRedirect($request, LoginIdentity::fromMemberAccount($account))
        );
    }

    public function status(Request $request, AssociationSubscriptionAccessService $subscriptionAccess)
    {
        foreach (['web', 'member'] as $guard) {
            $account = Auth::guard($guard)->user();
            if ($account
                && (int) $request->session()->get("mfa.verified.{$guard}") === (int) $account->getAuthIdentifier()
            ) {
                return response()->json([
                    'status' => 'authenticated',
                    'redirect' => $account instanceof Users
                        ? $this->userPostLoginRedirect($request, $account, $subscriptionAccess)
                        : app(IdentitySpaceService::class)->postLoginRedirect($request, LoginIdentity::fromMemberAccount($account)),
                ]);
            }
        }

        $pending = $request->session()->get('mfa.pending');
        $challenge = is_array($pending) ? $this->pendingChallenge($pending) : null;
        if (! $challenge) {
            return response()->json(['status' => 'expired'], 404);
        }

        $state = $challenge->expires_at->isPast()
            ? 'expired'
            : ($challenge->decision ?? 'pending');

        return response()->json(['status' => $state]);
    }

    public function complete(Request $request, AssociationSubscriptionAccessService $subscriptionAccess): RedirectResponse
    {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending) || ! in_array($pending['guard'] ?? null, ['web', 'member'], true)) {
            foreach (['web', 'member'] as $guard) {
                $account = Auth::guard($guard)->user();
                if ($account
                    && (int) $request->session()->get("mfa.verified.{$guard}") === (int) $account->getAuthIdentifier()
                ) {
                    $redirect = $account instanceof Users
                        ? $this->userPostLoginRedirect($request, $account, $subscriptionAccess, consume: true)
                        : app(IdentitySpaceService::class)->postLoginRedirect($request, LoginIdentity::fromMemberAccount($account));

                    return redirect($redirect);
                }
            }

            return redirect()->route('login');
        }

        $account = DB::transaction(function () use ($pending, $subscriptionAccess) {
            $challenge = $this->pendingChallenge($pending, lock: true);
            if (! $challenge
                || $challenge->decision !== 'approved'
                || $challenge->expires_at->isPast()
                || $challenge->consumed_at
            ) {
                return null;
            }

            $account = $this->accountForPending($pending);
            if (! $account || ! $this->accountCanLogin($account, $subscriptionAccess)) {
                return null;
            }

            $challenge->forceFill(['consumed_at' => now()])->save();

            return $account;
        });

        if (! $account) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login')->withErrors([
                'email' => 'La demande n’a pas été approuvée ou n’est plus valide. Veuillez vous reconnecter.',
            ]);
        }

        $guard = $pending['guard'];
        Auth::guard($guard)->login($account);
        $request->session()->forget('mfa.pending');
        $request->session()->regenerate();
        $request->session()->put("mfa.verified.{$guard}", (int) $account->getAuthIdentifier());

        if ($account instanceof Users) {
            if ($account->isSuperAdmin()) {
                $request->session()->forget('active_association_id');
            }
            $account->update(['last_login_at' => now()]);
            AccountStatus::promotePendingUserToActive($account);

            AuditLog::create([
                'association_id' => $account->effectiveAssociationId(),
                'user_id' => $account->id,
                'action' => 'connexion_mfa_verifiee',
                'ip_address' => $request->ip(),
            ]);

            $redirect = $this->userPostLoginRedirect($request, $account, $subscriptionAccess, consume: true);

            return redirect($redirect);
        }

        return redirect(
            app(IdentitySpaceService::class)->postLoginRedirect($request, LoginIdentity::fromMemberAccount($account))
        );
    }

    public function decision(Request $request, string $token): InertiaResponse
    {
        $challenge = $this->challengeByToken($token);
        abort_unless($challenge, 404);
        $decision = $request->query('decision');
        abort_unless(in_array($decision, ['approved', 'denied'], true), 404);

        $account = $this->accountForChallenge($challenge);
        $state = $challenge->expires_at->isPast()
            ? 'expired'
            : ($challenge->decision === 'cancelled' ? 'expired' : ($challenge->decision ?? 'pending'));

        return Inertia::render('Auth/MfaEmailDecision', [
            'token' => $token,
            'decision' => $decision,
            'state' => $state,
            'submitted' => $request->boolean('result') || $state !== 'pending',
            'accountName' => $account ? $this->accountName($account) : 'Compte indisponible',
            'accountEmail' => $account ? $this->accountEmail($account) : '',
            'ipAddress' => $challenge->ip_address,
            'userAgent' => $challenge->user_agent,
            'requestedAt' => $challenge->created_at?->format('d/m/Y à H:i'),
        ]);
    }

    public function decide(
        Request $request,
        string $token,
        AssociationSubscriptionAccessService $subscriptionAccess
    ): RedirectResponse {
        $validated = $request->validate([
            'decision' => ['required', 'in:approved,denied'],
        ]);

        $challenge = DB::transaction(function () use ($token, $validated) {
            $challenge = $this->challengeByToken($token, lock: true);
            if (! $challenge) {
                return null;
            }

            if (! $challenge->decision && ! $challenge->expires_at->isPast()) {
                $challenge->forceFill([
                    'decision' => $validated['decision'],
                    'decided_at' => now(),
                ])->save();
            }

            return $challenge;
        });

        if (! $challenge) {
            abort(404);
        }

        if ($challenge->decision === 'approved' && $validated['decision'] === 'approved'
            && $this->sessionOwnsChallenge($request, $challenge)
        ) {
            return $this->complete($request, $subscriptionAccess);
        }

        if ($challenge->decision === 'denied' || $challenge->expires_at->isPast()) {
            if ($this->sessionOwnsChallenge($request, $challenge)) {
                $request->session()->forget('mfa.pending');

                $message = $challenge->decision === 'denied'
                    ? 'Cette connexion n’est pas autorisée.'
                    : 'Cette demande de connexion a expiré. Veuillez vous reconnecter.';

                return redirect()->route('login')->with('error', $message);
            }

            return redirect()->route('mfa.decision', [
                'token' => $token,
                'decision' => $validated['decision'],
                'result' => 1,
            ]);
        }

        if ($challenge->decision !== $validated['decision']) {
            return redirect()->route('mfa.decision', [
                'token' => $token,
                'decision' => $validated['decision'],
                'result' => 1,
            ]);
        }

        if ($validated['decision'] === 'approved' && $this->sessionOwnsChallenge($request, $challenge)) {
            return $this->complete($request);
        }

        if ($validated['decision'] === 'denied' && $this->sessionOwnsChallenge($request, $challenge)) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login')->with('error', 'Cette connexion n’est pas autorisée.');
        }

        return redirect()->route('mfa.decision', [
            'token' => $token,
            'decision' => $validated['decision'],
            'result' => 1,
        ]);
    }

    public function resend(Request $request, MfaChallengeService $mfa, PlatformSecuritySettingsService $securitySettings): RedirectResponse
    {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending) || ! in_array($pending['guard'] ?? null, ['web', 'member'], true)) {
            return redirect()->route('login');
        }

        $maxResends = $securitySettings->limite('mfa_resend_max_attempts');
        $resendKey = 'mfa-resend:'.($pending['guard']).':'.($pending['account_id'] ?? 0);
        if (RateLimiter::tooManyAttempts($resendKey, $maxResends)) {
            return back()->withErrors([
                'code' => 'Vous avez atteint la limite de demandes de nouveau code. Veuillez réessayer dans quelques minutes.',
            ]);
        }
        RateLimiter::hit($resendKey, 600);

        $account = $pending['guard'] === 'web'
            ? Users::find($pending['account_id'] ?? 0)
            : MemberAccount::with('member')->find($pending['account_id'] ?? 0);

        if (! $account || ! $account->requiresMfa()) {
            $request->session()->forget('mfa.pending');

            return redirect()->route('login');
        }

        $mfa->issue($account, $pending['guard'], $request);

        return back()->with('success', 'Un nouveau code de vérification a été envoyé par e-mail.');
    }

    public function updateMfaPreference(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $guard = Auth::guard('web')->check() ? 'web' : 'member';
        $account = Auth::guard($guard)->user();
        abort_unless($account, 401);

        $enabled = (bool) $validated['enabled'];
        if ($account instanceof Users && $account->isMfaMandatory() && ! $enabled) {
            throw ValidationException::withMessages([
                'enabled' => 'La double authentification est obligatoire pour les comptes administrateurs.',
            ]);
        }

        if ($enabled) {
            $email = $account instanceof Users ? $account->email : $account->member?->email;
            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw ValidationException::withMessages([
                    'enabled' => 'Ajoutez une adresse e-mail valide à votre compte avant d’activer la double authentification.',
                ]);
            }
        }

        $account->forceFill([
            'mfa_enabled' => $enabled || ($account instanceof Users && $account->isMfaMandatory()),
            'mfa_code_hash' => null,
            'mfa_expires_at' => null,
        ])->save();

        if ($enabled) {
            $request->session()->put("mfa.verified.{$guard}", (int) $account->getAuthIdentifier());

            return back()->with('success', 'La double authentification est activée. Elle sera demandée lors de vos prochaines connexions.');
        }

        $request->session()->forget("mfa.verified.{$guard}");

        return back()->with('success', 'La double authentification est désactivée pour ce compte.');
    }

    private function pendingChallenge(array $pending, bool $lock = false): ?MfaLoginChallenge
    {
        if (! in_array($pending['guard'] ?? null, ['web', 'member'], true)
            || empty($pending['challenge_id'])
        ) {
            return null;
        }

        $query = MfaLoginChallenge::whereKey($pending['challenge_id'])
            ->where('guard', $pending['guard'])
            ->where('account_id', $pending['account_id'] ?? 0)
            ->whereIn('account_type', $pending['guard'] === 'web'
                ? ['user', Users::class]
                : ['member', MemberAccount::class]);

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    private function sessionOwnsChallenge(Request $request, MfaLoginChallenge $challenge): bool
    {
        $pending = $request->session()->get('mfa.pending');
        if (! is_array($pending)) {
            return false;
        }

        return (int) ($pending['challenge_id'] ?? 0) === (int) $challenge->id
            && $this->pendingChallenge($pending) !== null;
    }

    private function challengeByToken(string $token, bool $lock = false): ?MfaLoginChallenge
    {
        $query = MfaLoginChallenge::where('token_hash', hash('sha256', $token));

        return $lock ? $query->lockForUpdate()->first() : $query->first();
    }

    private function accountForPending(array $pending): Users|MemberAccount|null
    {
        return ($pending['guard'] ?? null) === 'web'
            ? Users::find($pending['account_id'] ?? 0)
            : MemberAccount::with('member')->find($pending['account_id'] ?? 0);
    }

    private function accountForChallenge(MfaLoginChallenge $challenge): Users|MemberAccount|null
    {
        if (in_array($challenge->account_type, ['user', Users::class], true) && $challenge->guard === 'web') {
            return Users::find($challenge->account_id);
        }

        if (in_array($challenge->account_type, ['member', MemberAccount::class], true) && $challenge->guard === 'member') {
            return MemberAccount::with('member')->find($challenge->account_id);
        }

        return null;
    }

    private function accountCanLogin(
        Users|MemberAccount $account,
        AssociationSubscriptionAccessService $subscriptionAccess
    ): bool {
        if (! $account->requiresMfa() || $account->force_password_change) {
            return false;
        }

        if ($account instanceof Users) {
            $subscriptionExpired = $subscriptionAccess->isExpired($account->association);
            $subscriptionRecovery = $subscriptionExpired && $subscriptionAccess->canRecover($account);

            return ((! $subscriptionExpired && ! AccountStatus::isAssociationSuspended($account->association))
                    || $subscriptionRecovery)
                && AccountStatus::isUserAllowed($account)
                && AccountStatus::isRoleAllowed($account);
        }

        return $account->actif
            && $account->member
            && ! $subscriptionAccess->isExpired($account->member->association)
            && ! AccountStatus::isAssociationSuspended($account->member->association)
            && AccountStatus::isMemberAllowed($account->member);
    }

    private function userPostLoginRedirect(
        Request $request,
        Users $user,
        AssociationSubscriptionAccessService $subscriptionAccess,
        bool $consume = false
    ): string {
        if ($subscriptionAccess->isExpired($user->association) && $subscriptionAccess->canRecover($user)) {
            AssociationSubscriptionReturn::remember($request, (int) $user->effectiveAssociationId());
        }

        $subscriptionRedirect = AssociationSubscriptionReturn::destination($request, $user, consume: $consume);
        if ($subscriptionRedirect) {
            return $subscriptionRedirect;
        }

        if ($user->isSuperAdmin()) {
            return '/super-admin/dashboard';
        }

        if ($user->isPlatformAdmin()) {
            return $user->homePath();
        }

        return app(IdentitySpaceService::class)->postLoginRedirect($request, LoginIdentity::fromUser($user));
    }

    private function accountName(Users|MemberAccount $account): string
    {
        if ($account instanceof Users) {
            return $account->name;
        }

        return trim(($account->member?->prenom ?? '').' '.($account->member?->nom ?? ''))
            ?: $account->login;
    }

    private function accountEmail(Users|MemberAccount $account): string
    {
        return $account instanceof Users
            ? $account->email
            : ($account->member?->email ?: $account->login);
    }
}
