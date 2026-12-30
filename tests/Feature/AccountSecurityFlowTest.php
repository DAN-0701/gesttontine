<?php

namespace Tests\Feature;

use App\Models\MfaLoginChallenge;
use App\Models\Users;
use App\Notifications\LoginApprovalNotification;
use App\Notifications\TempPasswordNotification;
use App\Services\TemporaryPasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Modules\Association\Models\MemberAccount;
use Tests\TestCase;

class AccountSecurityFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_mot_de_passe_temporaire_est_hache_et_expire_apres_24_heures(): void
    {
        Notification::fake();
        $user = $this->superAdmin('temp-password@example.test', false);

        app(TemporaryPasswordService::class)->issue($user);

        $user->refresh();
        $this->assertTrue($user->force_password_change);
        $this->assertEqualsWithDelta(
            now()->addHours(24)->timestamp,
            $user->temporary_password_expires_at->timestamp,
            5
        );
        $this->assertFalse(Hash::check('secret', $user->password));
        $this->assertFalse($user->mfa_enabled);
        Notification::assertSentOnDemand(TempPasswordNotification::class);
    }

    public function test_le_mail_preserve_litteralement_les_caracteres_du_mot_de_passe_temporaire(): void
    {
        $temporaryPassword = '*Aa9#<tag>&[]/';
        $message = (new TempPasswordNotification($temporaryPassword))->toMail(new AnonymousNotifiable);
        $html = view($message->view['html'], $message->viewData)->render();
        $text = view($message->view['text'], $message->viewData)->render();

        $this->assertStringContainsString(
            htmlspecialchars($temporaryPassword, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            $html
        );
        $this->assertStringContainsString($temporaryPassword, $text);
    }

    public function test_le_premier_login_impose_le_changement_du_mot_de_passe_avant_la_mfa(): void
    {
        Notification::fake();
        $user = $this->superAdmin('first-login@example.test', true, true);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'TemporaryPassword123!',
        ])->assertOk()
            ->assertJsonPath('force_password_change', true)
            ->assertJsonPath('redirect', '/mot-de-passe-obligatoire');

        $this->assertAuthenticatedAs($user, 'web');
        $this->get('/dashboard')->assertRedirect('/mot-de-passe-obligatoire');

        $this->post('/mot-de-passe-obligatoire', [
            'password' => 'PersonalPassword456!',
            'password_confirmation' => 'PersonalPassword456!',
        ])->assertRedirect('/login');

        $user->refresh();
        $this->assertFalse($user->force_password_change);
        $this->assertNull($user->temporary_password_expires_at);
        $this->assertTrue(Hash::check('PersonalPassword456!', $user->password));
        $this->assertGuest('web');

        // La connexion avec le mot de passe personnel déclenche alors la MFA obligatoire.
        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'PersonalPassword456!',
        ])->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonPath('redirect', '/mfa/verify');
        Notification::assertSentOnDemand(LoginApprovalNotification::class);
    }

    public function test_le_parcours_mot_de_passe_oublie_renvoie_vers_mfa_apres_le_changement(): void
    {
        Notification::fake();
        $user = $this->superAdmin('forgot-password@example.test', true);
        $oldHash = $user->password;

        $this->postJson('/password/forgot', ['email' => $user->email])
            ->assertOk()
            ->assertJsonPath('success', true);

        // Le mot de passe actuel ne doit plus être écrasé avant validation du lien.
        $this->assertSame($oldHash, $user->fresh()->password);

        $plainToken = null;
        Notification::assertSentOnDemand(\App\Notifications\PasswordResetLinkNotification::class, function ($notification) use (&$plainToken) {
            $mail = $notification->toMail((object) []);
            if (preg_match('#/reinitialiser-mot-de-passe/([^?]+)#', $mail->actionUrl, $m)) {
                $plainToken = urldecode($m[1]);
            }

            return true;
        });
        $this->assertNotEmpty($plainToken);

        $this->get(route('password.reset', ['token' => $plainToken, 'email' => $user->email]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Auth/ResetPassword'));

        $this->post('/reinitialiser-mot-de-passe', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'PersonalPassword456!',
            'password_confirmation' => 'DifferentPassword789!',
        ])->assertSessionHasErrors('password');

        $this->post('/reinitialiser-mot-de-passe', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'PersonalPassword456!',
            'password_confirmation' => 'PersonalPassword456!',
        ])->assertRedirect('/login');

        $user->refresh();
        $this->assertFalse($user->force_password_change);
        $this->assertNull($user->temporary_password_expires_at);
        $this->assertTrue(Hash::check('PersonalPassword456!', $user->password));
        $this->assertGuest('web');

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'PersonalPassword456!',
        ])->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonPath('redirect', '/mfa/verify');

        $token = $this->decisionToken();
        $this->post('/mfa/decision/'.$token, ['decision' => 'approved'])
            ->assertRedirect('/super-admin/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_un_mot_de_passe_temporaire_expire_ne_permet_pas_de_se_connecter(): void
    {
        $user = $this->superAdmin('expired-password@example.test', true, true, now()->subMinute());

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'TemporaryPassword123!',
        ])->assertUnauthorized()
            ->assertJsonPath('message', 'Votre mot de passe temporaire a expiré. Demandez-en un nouveau par e-mail.');

        $this->assertGuest('web');
    }

    public function test_un_super_administrateur_ne_peut_pas_desactiver_la_mfa(): void
    {
        $user = $this->superAdmin('mandatory-mfa@example.test', false, false);

        $this->actingAs($user, 'web')
            ->post('/profil/mfa', ['enabled' => false])
            ->assertSessionHasErrors('enabled');

        $this->assertTrue($user->fresh()->isMfaMandatory());
    }

    public function test_un_utilisateur_connecte_change_son_mot_de_passe_sans_redemander_la_mfa(): void
    {
        Notification::fake();
        $user = $this->superAdmin('profile-password@example.test', true);

        $this->actingAs($user, 'web')
            ->post('/profil/password', [
                'old_password' => 'PersonalPassword456!',
                'password' => 'UpdatedPassword789!',
                'password_confirmation' => 'UpdatedPassword789!',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Votre mot de passe a été modifié avec succès.');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertTrue(Hash::check('UpdatedPassword789!', $user->fresh()->password));
        $this->assertSame((int) $user->id, (int) session('mfa.verified.web'));
        Notification::assertNothingSent();
    }

    public function test_un_membre_peut_desactiver_la_mfa_depuis_son_profil(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association MFA',
            'statut' => 'en_activite',
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Membre',
            'prenom' => 'MFA',
            'email' => 'membre-mfa@example.test',
            'telephone' => '0102232526',
            'adresse' => 'Abidjan',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $account = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'membre-mfa@example.test',
            'password' => 'PersonalPassword456!',
            'actif' => true,
            'mfa_enabled' => true,
        ]);

        $this->actingAs($account, 'member')
            ->post('/membre/profil/mfa', ['enabled' => false])
            ->assertRedirect();

        $this->assertFalse($account->fresh()->mfa_enabled);
    }

    public function test_un_membre_peut_activer_la_mfa_sans_deconnexion_ni_demande_immediate(): void
    {
        Notification::fake();
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association activation MFA',
            'statut' => 'en_activite',
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Membre',
            'prenom' => 'Activation',
            'email' => 'membre-activation@example.test',
            'telephone' => '0102232528',
            'adresse' => 'Abidjan',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $account = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'membre-activation@example.test',
            'password' => 'PersonalPassword456!',
            'actif' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($account, 'member')
            ->post('/membre/profil/mfa', ['enabled' => true])
            ->assertRedirect()
            ->assertSessionHas('success', 'La double authentification est activée. Elle sera demandée lors de vos prochaines connexions.');

        $this->assertTrue($account->fresh()->mfa_enabled);
        $this->assertAuthenticatedAs($account, 'member');
        $this->assertSame((int) $account->id, (int) session('mfa.verified.member'));
        $this->assertSame(0, MfaLoginChallenge::where('account_id', $account->id)->count());
        Notification::assertNothingSent();
    }

    public function test_une_demande_mfa_doit_etre_approuvee_une_seule_fois_avant_la_connexion(): void
    {
        Notification::fake();
        $user = $this->superAdmin('mfa-login@example.test', true);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'PersonalPassword456!',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        $this->assertGuest('web');
        $this->post('/mfa/verify', ['code' => '123456'])->assertMethodNotAllowed();
        $challenge = MfaLoginChallenge::firstOrFail();
        $this->assertSame('user', $challenge->account_type);
        $this->assertSame('127.0.0.1', $challenge->ip_address);
        $this->assertNotNull($challenge->user_agent);

        $token = $this->decisionToken();
        $this->get('/mfa/decision/'.$token.'?decision=approved')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Auth/MfaEmailDecision')
                ->where('state', 'pending')
                ->where('decision', 'approved')
            );
        $this->getJson('/mfa/status')->assertOk()->assertJsonPath('status', 'pending');
        $this->post('/mfa/decision/'.$token, ['decision' => 'approved'])
            ->assertRedirect('/super-admin/dashboard');
        $this->post('/mfa/decision/'.$token, ['decision' => 'denied'])
            ->assertRedirectContains('decision=denied');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNull($user->fresh()->mfa_code_hash);
        $this->assertSame((int) $user->id, (int) session('mfa.verified.web'));
        $this->assertNotNull($challenge->fresh()->consumed_at);
        $this->assertSame('approved', $challenge->fresh()->decision);
    }

    public function test_une_demande_mfa_refusee_ne_connecte_pas_le_compte(): void
    {
        Notification::fake();
        $user = $this->superAdmin('mfa-denied@example.test', true);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'PersonalPassword456!',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        $token = $this->decisionToken();
        $this->post('/mfa/decision/'.$token, ['decision' => 'denied'])
            ->assertRedirect('/login')
            ->assertSessionHas('error', 'Cette connexion n’est pas autorisée.');

        $this->assertGuest('web');
    }

    public function test_un_membre_peut_approuver_sa_demande_de_connexion_par_email(): void
    {
        Notification::fake();
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association MFA membre',
            'statut' => 'en_activite',
        ]);
        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Membre',
            'prenom' => 'MFA',
            'email' => 'membre-connexion@example.test',
            'telephone' => '0102232527',
            'adresse' => 'Abidjan',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);
        $account = MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'membre-connexion@example.test',
            'password' => 'PersonalPassword456!',
            'actif' => true,
            'mfa_enabled' => true,
        ]);

        $this->postJson('/login', [
            'email' => $account->login,
            'password' => 'PersonalPassword456!',
        ])->assertOk()->assertJsonPath('mfa_required', true);

        $token = $this->decisionToken();
        $this->post('/mfa/decision/'.$token, ['decision' => 'approved'])
            ->assertRedirect('/membre/dashboard');

        $this->assertAuthenticatedAs($account, 'member');
    }

    private function superAdmin(
        string $email,
        bool $mfaEnabled = true,
        bool $forcePasswordChange = false,
        mixed $expiresAt = null,
    ): Users {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Administrateur de sécurité',
            'email' => $email,
            'password' => $forcePasswordChange ? 'TemporaryPassword123!' : 'PersonalPassword456!',
            'role' => 'super_admin',
            'force_password_change' => $forcePasswordChange,
            'temporary_password_expires_at' => $expiresAt ?? ($forcePasswordChange ? now()->addHours(24) : null),
            'mfa_enabled' => $mfaEnabled,
        ]);
    }

    private function decisionToken(): string
    {
        $token = '';
        Notification::assertSentOnDemand(
            LoginApprovalNotification::class,
            function (LoginApprovalNotification $notification) use (&$token): bool {
                $mail = $notification->toMail(new AnonymousNotifiable);
                $rendered = $mail->render();
                $this->assertStringContainsString('Oui, c’est moi', $rendered);
                $this->assertStringContainsString('Non, ce n’est pas moi', $rendered);
                $this->assertStringContainsString('button-success', $rendered);
                $this->assertStringContainsString('button-error', $rendered);

                $property = new \ReflectionProperty($notification, 'approveUrl');
                $url = (string) $property->getValue($notification);
                $token = basename((string) parse_url($url, PHP_URL_PATH));

                return true;
            }
        );

        return $token;
    }

    private function temporaryPassword(): string
    {
        $password = '';
        Notification::assertSentOnDemand(
            TempPasswordNotification::class,
            function (TempPasswordNotification $notification) use (&$password): bool {
                $property = new \ReflectionProperty($notification, 'tempPassword');
                $password = (string) $property->getValue($notification);

                return true;
            }
        );

        return $password;
    }
}
