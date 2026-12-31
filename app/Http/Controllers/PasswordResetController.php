<?php

namespace App\Http\Controllers;

use App\Models\Users;
use App\Notifications\PasswordResetLinkNotification;
use App\Support\AccountStatus;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\MemberAccount;
use Modules\Members\Models\members as Member;

class PasswordResetController extends Controller
{
    private const RESET_TOKEN_TTL_MINUTES = 60;

    /**
     * Traiter la demande de mot de passe oublié (Utilisateurs & Membres)
     * - NE REMPLACE JAMAIS le mot de passe actuel (empêche le déni de service ciblé)
     * - Génère un jeton sécurisé à usage unique stocké sous forme hachée
     * - Limitation par compte ET par IP
     * - Réponse générique systématique (anti-énumération)
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = trim(strtolower((string) $request->input('email')));
        $genericResponse = response()->json([
            'success' => true,
            'message' => 'Si cette adresse e-mail existe dans notre système, un lien de réinitialisation a été envoyé.',
        ]);

        $securitySettings = app(\App\Services\PlatformSecuritySettingsService::class);
        $maxForgot = $securitySettings->limite('password_forgot_max_attempts');
        $accountKey = 'pwd-reset-email:'.sha1($email);
        $ipKey = 'pwd-reset-ip:'.$request->ip();

        if (RateLimiter::tooManyAttempts($accountKey, $maxForgot) || RateLimiter::tooManyAttempts($ipKey, max(10, $maxForgot * 2))) {
            return $genericResponse;
        }

        RateLimiter::hit($accountKey, 900);
        RateLimiter::hit($ipKey, 900);

        $user = Users::where('email', $email)->first();

        if ($user) {
            $token = $this->issueResetToken($email);
            $resetUrl = route('password.reset', ['token' => $token, 'email' => $email]);
            Notification::route('mail', $email)
                ->notify(new PasswordResetLinkNotification($resetUrl, self::RESET_TOKEN_TTL_MINUTES));

            AuditLog::create([
                'association_id' => $user->association_id,
                'user_id' => $user->id,
                'action' => 'demande_reinitialisation_mot_de_passe_utilisateur',
                'model_type' => 'Users',
                'model_id' => $user->id,
                'nouvelles_valeurs' => ['email' => $email],
                'ip_address' => $request->ip(),
            ]);
        } else {
            $memberAccount = MemberAccount::where('login', $email)->first();
            $member = null;

            if ($memberAccount) {
                $member = Member::withoutGlobalScopes()->find($memberAccount->member_id);
            } else {
                $member = Member::withoutGlobalScopes()->where('email', $email)->first();
                if ($member) {
                    $memberAccount = MemberAccount::where('member_id', $member->id)->first();
                }
            }

            $targetEmail = $member?->email ?: ($memberAccount ? $email : null);
            if ($memberAccount && $targetEmail) {
                $token = $this->issueResetToken($email);
                $resetUrl = route('password.reset', ['token' => $token, 'email' => $email]);
                Notification::route('mail', $targetEmail)
                    ->notify(new PasswordResetLinkNotification($resetUrl, self::RESET_TOKEN_TTL_MINUTES));

                AuditLog::create([
                    'association_id' => $member?->association_id,
                    'action' => 'demande_reinitialisation_mot_de_passe_membre',
                    'model_type' => 'MemberAccount',
                    'model_id' => $memberAccount->id,
                    'nouvelles_valeurs' => ['email' => $email, 'member_id' => $memberAccount->member_id],
                    'ip_address' => $request->ip(),
                ]);
            }
        }

        return $genericResponse;
    }

    /**
     * Formulaire de réinitialisation de mot de passe via lien sécurisé.
     */
    public function showResetForm(Request $request, string $token)
    {
        return Inertia::render('Auth/ResetPassword', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Valide le jeton à usage unique, met à jour le mot de passe,
     * fait tourner le remember_token et révoque toutes les sessions.
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'token' => 'required|string',
            'email' => 'required|email',
            'password' => [
                'required',
                'string',
                Password::min(10)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
        ], [
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min' => 'Le mot de passe doit contenir au moins 10 caractères.',
            'password.mixed' => 'Le mot de passe doit contenir au moins une majuscule et une minuscule.',
            'password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
            'password.symbols' => 'Le mot de passe doit contenir au moins un caractère spécial.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        $email = trim(strtolower((string) $request->input('email')));
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        if (! $record || ! $record->created_at || ! Hash::check((string) $request->input('token'), (string) $record->token)) {
            return back()->withErrors(['token' => 'Lien de réinitialisation invalide ou déjà utilisé.']);
        }

        if (Carbon::parse($record->created_at)->addMinutes(self::RESET_TOKEN_TTL_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return back()->withErrors(['token' => 'Ce lien de réinitialisation a expiré. Veuillez en demander un nouveau.']);
        }

        $newPasswordHash = Hash::make((string) $request->input('password'));
        $updated = false;

        $user = Users::where('email', $email)->first();
        if ($user) {
            $user->forceFill([
                'password' => $newPasswordHash,
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
                'remember_token' => Str::random(60),
            ])->save();
            AccountStatus::promotePendingUserToActive($user);
            $this->revokeAllSessionsForUserId((int) $user->id);

            AuditLog::create([
                'association_id' => $user->association_id,
                'user_id' => $user->id,
                'action' => 'reinitialisation_mot_de_passe_utilisateur',
                'model_type' => 'Users',
                'model_id' => $user->id,
                'ip_address' => $request->ip(),
            ]);
            $updated = true;
        } else {
            $memberAccount = MemberAccount::where('login', $email)->first();
            if (! $memberAccount) {
                $member = Member::withoutGlobalScopes()->where('email', $email)->first();
                if ($member) {
                    $memberAccount = MemberAccount::where('member_id', $member->id)->first();
                }
            }

            if ($memberAccount) {
                $memberAccount->forceFill([
                    'password' => $newPasswordHash,
                    'force_password_change' => false,
                    'temporary_password_expires_at' => null,
                    'mfa_code_hash' => null,
                    'mfa_expires_at' => null,
                    'remember_token' => Str::random(60),
                ])->save();
                $this->revokeAllSessionsForUserId((int) $memberAccount->id);

                AuditLog::create([
                    'association_id' => $memberAccount->member?->association_id,
                    'action' => 'reinitialisation_mot_de_passe_membre',
                    'model_type' => 'MemberAccount',
                    'model_id' => $memberAccount->id,
                    'ip_address' => $request->ip(),
                ]);
                $updated = true;
            }
        }

        // Jeton strictement à usage unique.
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        if (! $updated) {
            return back()->withErrors(['token' => 'Lien de réinitialisation invalide ou déjà utilisé.']);
        }

        return redirect()->route('login')->with(
            'success',
            'Votre mot de passe a été réinitialisé avec succès. Connectez-vous avec votre nouveau mot de passe.'
        );
    }

    /**
     * Page de changement de mot de passe obligatoire
     */
    public function showChangeRequired()
    {
        return Inertia::render('Auth/ChangeRequiredPassword');
    }

    /**
     * Enregistrer le nouveau mot de passe choisi par l'utilisateur ou le membre,
     * révoquer toutes les autres sessions et rediriger vers la page de connexion.
     */
    public function updateChangeRequired(Request $request)
    {
        $request->validate([
            'password' => [
                'required',
                'string',
                Password::min(10)->mixedCase()->numbers()->symbols(),
                'confirmed',
            ],
            'old_password' => 'nullable|string',
        ], [
            'password.required' => 'Le nouveau mot de passe est obligatoire.',
            'password.min' => 'Le mot de passe doit contenir au moins 10 caractères.',
            'password.mixed' => 'Le mot de passe doit contenir au moins une majuscule et une minuscule.',
            'password.numbers' => 'Le mot de passe doit contenir au moins un chiffre.',
            'password.symbols' => 'Le mot de passe doit contenir au moins un caractère spécial.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ]);

        if (Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();

            // Défense en profondeur : si ce n'est PAS une première connexion
            // (force_password_change = false), exiger l'ancien mot de passe.
            if (! $user->force_password_change) {
                $old = (string) $request->input('old_password', '');
                if ($old === '' || ! Hash::check($old, $user->password)) {
                    return back()->withErrors([
                        'old_password' => 'L’ancien mot de passe est obligatoire pour modifier votre mot de passe.',
                    ]);
                }
            }

            $user->forceFill([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
                'remember_token' => Str::random(60),
            ])->save();
            AccountStatus::promotePendingUserToActive($user);
            $this->revokeAllSessionsForUserId((int) $user->id);

            Auth::guard('web')->logout();
            Auth::guard('member')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with(
                'success',
                'Votre nouveau mot de passe a été défini avec succès. Connectez-vous maintenant avec votre adresse e-mail et votre nouveau mot de passe.'
            );
        }

        if (Auth::guard('member')->check()) {
            $memberAccount = Auth::guard('member')->user();

            if (! $memberAccount->force_password_change) {
                $old = (string) $request->input('old_password', '');
                if ($old === '' || ! Hash::check($old, $memberAccount->password)) {
                    return back()->withErrors([
                        'old_password' => 'L’ancien mot de passe est obligatoire pour modifier votre mot de passe.',
                    ]);
                }
            }

            $memberAccount->forceFill([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
                'remember_token' => Str::random(60),
            ])->save();
            $this->revokeAllSessionsForUserId((int) $memberAccount->id);

            Auth::guard('member')->logout();
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with(
                'success',
                'Votre nouveau mot de passe a été défini avec succès. Connectez-vous maintenant avec votre identifiant et votre nouveau mot de passe.'
            );
        }

        return redirect()->route('login');
    }

    private function issueResetToken(string $email): string
    {
        $plainToken = Str::random(64);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($plainToken),
                'created_at' => now(),
            ]
        );

        return $plainToken;
    }

    private function revokeAllSessionsForUserId(int $userId): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $userId)->delete();
        }
    }
}
