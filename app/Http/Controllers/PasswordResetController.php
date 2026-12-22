<?php

namespace App\Http\Controllers;

use App\Models\Users;
use App\Services\MfaChallengeService;
use App\Services\TemporaryPasswordService;
use App\Support\AccountStatus;
use App\Support\AssociationSubscriptionReturn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Modules\Association\Models\AuditLog;
use Modules\Association\Models\MemberAccount;
use Modules\Members\Models\members as Member;

class PasswordResetController extends Controller
{
    /**
     * Traiter la demande de mot de passe oublié (Utilisateurs & Membres)
     * - Génère un mot de passe temporaire aléatoire
     * - Hash et sauvegarde dans users ou member_accounts
     * - force_password_change = true
     * - Envoie la notification par email + journalisation
     * - Message générique systématique (ne jamais afficher le mot de passe)
     */
    public function forgotPassword(Request $request, TemporaryPasswordService $temporaryPasswords)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = trim(strtolower($request->input('email')));
        $user = Users::where('email', $email)->first();

        if ($user) {
            $temporaryPasswords->issue($user);

            AuditLog::create([
                'association_id' => $user->association_id,
                'user_id' => $user->id,
                'action' => 'mot_de_passe_oublie_utilisateur',
                'model_type' => 'Users',
                'model_id' => $user->id,
                'nouvelles_valeurs' => ['email' => $email],
                'ip_address' => $request->ip(),
            ]);
        } else {
            // Vérifier s'il s'agit d'un compte Membre (member_accounts / members)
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

            if ($memberAccount) {
                $temporaryPasswords->issue($memberAccount);

                AuditLog::create([
                    'association_id' => $member?->association_id,
                    'action' => 'mot_de_passe_oublie_membre',
                    'model_type' => 'MemberAccount',
                    'model_id' => $memberAccount->id,
                    'nouvelles_valeurs' => ['email' => $email, 'member_id' => $memberAccount->member_id],
                    'ip_address' => $request->ip(),
                ]);
            }
        }

        // Message générique de sécurité imposé
        return response()->json([
            'success' => true,
            'message' => 'Si cette adresse e-mail existe dans notre système, un mot de passe temporaire a été envoyé.',
        ]);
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
     * puis rediriger vers la page de connexion classique.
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
            $user->update([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
            ]);
            AccountStatus::promotePendingUserToActive($user);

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
            $memberAccount->update([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
                'temporary_password_expires_at' => null,
                'mfa_code_hash' => null,
                'mfa_expires_at' => null,
            ]);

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
}
