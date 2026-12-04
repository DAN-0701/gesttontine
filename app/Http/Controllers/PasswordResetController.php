<?php

namespace App\Http\Controllers;

use App\Models\Users;
use App\Notifications\TempPasswordNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification as MailNotification;
use Illuminate\Support\Str;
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
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = trim(strtolower($request->input('email')));
        $user = Users::where('email', $email)->first();

        if ($user) {
            $tempPassword = Str::password(10, letters: true, numbers: true, symbols: false, spaces: false);

            $user->update([
                'password' => Hash::make($tempPassword),
                'force_password_change' => true,
            ]);

            try {
                $user->notify(new TempPasswordNotification($tempPassword));
            } catch (\Throwable $e) {
                // Ne jamais journaliser un mot de passe en clair.
                Log::warning("Impossible d'envoyer le mot de passe temporaire à l'utilisateur {$email}.");
            }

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
                $tempPassword = Str::password(10, letters: true, numbers: true, symbols: false, spaces: false);

                $memberAccount->update([
                    'password' => Hash::make($tempPassword),
                    'force_password_change' => true,
                ]);

                try {
                    MailNotification::route('mail', $email)->notify(new TempPasswordNotification($tempPassword));
                } catch (\Throwable $e) {
                    // Ne jamais journaliser un mot de passe en clair.
                    Log::warning("Impossible d'envoyer le mot de passe temporaire au membre {$email}.");
                }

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
     * Enregistrer le nouveau mot de passe choisi par l'utilisateur ou le membre
     */
    public function updateChangeRequired(Request $request)
    {
        $request->validate([
            'password' => 'required|string|min:8|confirmed',
        ]);

        if (Auth::guard('web')->check()) {
            $user = Auth::guard('web')->user();
            $user->update([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
            ]);

            return redirect()->route('dashboard')->with('success', 'Votre mot de passe a été mis à jour avec succès.');
        }

        if (Auth::guard('member')->check()) {
            $memberAccount = Auth::guard('member')->user();
            $memberAccount->update([
                'password' => Hash::make($request->input('password')),
                'force_password_change' => false,
            ]);

            return redirect()->route('membre.dashboard')->with('success', 'Votre mot de passe a été mis à jour avec succès.');
        }

        return redirect()->route('login');
    }
}
