<?php

namespace Tests\Feature;

use App\Mail\PlatformTestEmail;
use App\Models\MfaLoginChallenge;
use App\Models\Users;
use App\Services\MfaChallengeService;
use App\Services\PlatformSecuritySettingsService;
use App\Services\TemporaryPasswordService;
use App\Support\PlatformNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\ParametrePlateforme;
use Tests\TestCase;

class PlatformNavigationAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Nav',
            'email' => 'super.nav@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    /** @param list<string> $permissions */
    private function platformAdmin(array $permissions = []): Users
    {
        $roleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');

        if ($roleId) {
            DB::table('roles_permissions')->where('role_id', $roleId)->delete();
        }

        $user = Users::create([
            'association_id' => null,
            'is_super_admin' => false,
            'role_id' => $roleId ?: null,
            'name' => 'Admin Plateforme Nav',
            'email' => 'plateforme.nav@example.test',
            'password' => bcrypt('secret'),
            'role' => 'platform_admin',
        ]);

        foreach ($permissions as $nom) {
            $permissionId = (int) DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->value('id');
            if ($permissionId) {
                DB::table('user_permissions')->insert([
                    'association_id' => null,
                    'user_id' => $user->id,
                    'permission_id' => $permissionId,
                    'autorise' => true,
                    'locked_by_superadmin' => true,
                ]);
            }
        }

        return $user;
    }

    public function test_le_super_admin_dispose_des_six_groupes_de_navigation(): void
    {
        $super = $this->superAdmin();
        $groupes = PlatformNavigation::groups($super);

        $this->assertCount(6, $groupes);
        $this->assertSame([
            'Tableau de bord',
            'Pilotage',
            'Accès utilisateurs',
            'Activités',
            'Configuration',
            'Sécurité et audit',
        ], array_column($groupes, 'label'));

        $acces = collect($groupes)->firstWhere('key', 'acces-utilisateurs');
        $this->assertContains('Administrateurs plateforme', array_column($acces['items'], 'label'));
        $configuration = collect($groupes)->firstWhere('key', 'configuration');
        $this->assertContains('Sécurité des comptes et emails', array_column($configuration['items'], 'label'));

        $this->actingAs($super, 'web')
            ->get('/super-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Dashboard')
                ->has('platformNavigation', 6));
    }

    public function test_la_navigation_de_ladmin_plateforme_est_filtree_par_les_permissions_serveur(): void
    {
        $roleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'platform_admin')
            ->value('id');
        if ($roleId) {
            DB::table('roles_permissions')->where('role_id', $roleId)->delete();
        }

        $platform = $this->platformAdmin([
            'consulter_statistiques_plateforme',
            'gerer_associations_plateforme',
            'gerer_roles_plateforme',
            'consulter_audit_plateforme',
        ]);

        $groupes = PlatformNavigation::groups($platform);
        $this->assertNotContains('Administrateurs plateforme', array_column(
            collect($groupes)->firstWhere('key', 'acces-utilisateurs')['items'],
            'label'
        ));
        $configuration = collect($groupes)->firstWhere('key', 'configuration');
        $this->assertNotNull($configuration);
        $this->assertSame(['Rôles utilisateurs'], array_column($configuration['items'], 'label'));
        $this->assertNotContains('Sécurité des comptes et emails', array_column($configuration['items'], 'label'));

        $this->actingAs($platform, 'web')
            ->get('/super-admin/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('platformNavigation', collect($groupes)->values()->all()));

        $this->actingAs($platform, 'web')->get('/super-admin/super-admins')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/super-admin/securite-comptes-emails')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/super-admin/parametres')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/super-admin/configuration-app')->assertForbidden();
        $this->actingAs($platform, 'web')->get('/super-admin/cautions-penalites')->assertOk();
        $this->actingAs($platform, 'web')->get('/super-admin/historique-interventions')->assertOk();
        $this->actingAs($platform, 'web')->get('/super-admin/restrictions-securite')->assertOk();
    }

    public function test_les_sondes_de_modules_ne_renvoient_jamais_de_json_brut_a_une_visite_inertia(): void
    {
        $platform = $this->platformAdmin(['gerer_associations_plateforme']);
        $super = $this->superAdmin();
        // La version Inertia calculee par le middleware derive du manifest build :
        // on la reproduit pour isoler le comportement des sondes de module.
        $manifest = public_path('build/manifest.json');
        $version = file_exists($manifest) ? hash_file('xxh128', $manifest) : '';

        // Sans consulter_statistiques_plateforme, homePath() pointe vers la
        // premiere page accessible (/super-admin/associations), pas le dashboard.
        $this->actingAs($platform, 'web')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Version', $version)
            ->get('/modules/administrateur-plateforme')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', '/super-admin/associations');

        $this->actingAs($platform, 'web')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Version', $version)
            ->get('/administrateur-plateforme')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', '/super-admin/associations');

        $this->actingAs($platform, 'web')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Version', $version)
            ->get('/modules/administrateur-plateforme/associations')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', '/super-admin/associations');

        $this->actingAs($super, 'web')
            ->withHeader('X-Inertia', 'true')
            ->withHeader('X-Inertia-Version', $version)
            ->get('/modules/super-admin')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location', '/super-admin/dashboard');
    }

    public function test_les_durees_de_validite_sont_bornees_et_affectent_les_nouveaux_codes(): void
    {
        $super = $this->superAdmin();
        $settings = app(PlatformSecuritySettingsService::class);

        $this->assertSame(10, $settings->duree('mfa_challenge_ttl_minutes'));
        $this->assertSame(24, $settings->duree('temporary_password_ttl_hours'));
        $this->assertSame(5, $settings->duree('rattachement_code_ttl_minutes'));
        $this->assertSame(15, $settings->duree('rattachement_confirmation_ttl_minutes'));

        $this->actingAs($super, 'web')->post('/super-admin/securite-comptes-emails/durees', [
            'mfa_challenge_ttl_minutes' => 999,
            'temporary_password_ttl_hours' => 3,
            'rattachement_code_ttl_minutes' => 0,
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame(60, $settings->duree('mfa_challenge_ttl_minutes'));
        $this->assertSame(3, $settings->duree('temporary_password_ttl_hours'));
        $this->assertSame(1, $settings->duree('rattachement_code_ttl_minutes'));

        Notification::fake();
        $request = Request::create('/login', 'POST', [], [], [], ['REMOTE_ADDR' => '127.0.0.1']);
        $request->setLaravelSession($this->app['session.store']);
        $mfa = app(MfaChallengeService::class)->issue($super, 'web', $request);
        $challenge = MfaLoginChallenge::latest('id')->first();
        $this->assertEqualsWithDelta(now()->addMinutes(60)->timestamp, $challenge->expires_at->timestamp, 5);
        $this->assertStringContainsString('*', $mfa);

        app(TemporaryPasswordService::class)->issue($super);
        $super->refresh();
        $this->assertEqualsWithDelta(now()->addHours(3)->timestamp, $super->temporary_password_expires_at->timestamp, 5);
    }

    public function test_les_modeles_demails_acceptent_uniquement_les_variables_controlees_et_sont_restaurables(): void
    {
        $super = $this->superAdmin();
        $this->actingAs($super, 'web')->get('/super-admin/securite-comptes-emails')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/SecuriteComptesEmails/Index')
                ->has('modeles')
                ->where('parametresEnvoi.secrets_exposes', false));

        $this->actingAs($super, 'web')->post('/super-admin/securite-comptes-emails/modeles', [
            'cle' => 'identity_confirmation',
            'sujet' => 'Confirmation {{message}}',
            'corps' => 'Bonjour, {{message}} -> {{lien_confirmation}}',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $rendu = app(PlatformSecuritySettingsService::class)->rendreModele('identity_confirmation', [
            'message' => 'Demande recue',
            'libelle_action' => 'Confirmer',
            'lien_confirmation' => 'https://exemple.test/confirmer',
        ]);
        $this->assertSame('Confirmation Demande recue', $rendu['sujet']);
        $this->assertStringContainsString('https://exemple.test/confirmer', $rendu['corps']);

        $this->actingAs($super, 'web')->post('/super-admin/securite-comptes-emails/modeles', [
            'cle' => 'identity_confirmation',
            'sujet' => 'Objet',
            'corps' => 'Execution : {{ system("id") }}',
        ])->assertSessionHasErrors('modele');

        $this->actingAs($super, 'web')->post('/super-admin/securite-comptes-emails/modeles', [
            'cle' => 'identity_confirmation',
            'sujet' => 'Objet',
            'corps' => '<script>alert(1)</script>',
        ])->assertSessionHasErrors('modele');

        $this->actingAs($super, 'web')->postJson('/super-admin/securite-comptes-emails/modeles/apercu', [
            'cle' => 'identity_confirmation',
        ])->assertOk()->assertJsonStructure(['sujet', 'corps']);

        $this->actingAs($super, 'web')->post('/super-admin/securite-comptes-emails/modeles/restaurer', [
            'cle' => 'identity_confirmation',
        ])->assertRedirect();

        $modele = app(PlatformSecuritySettingsService::class)->modele('identity_confirmation');
        $this->assertFalse($modele['personnalise']);
        $this->assertNull(ParametrePlateforme::valeur('securite.modele.identity_confirmation'));
    }

    public function test_le_mail_de_test_est_envoye_uniquement_au_super_admin_lui_meme(): void
    {
        Mail::fake();
        $super = $this->superAdmin();

        $this->actingAs($super, 'web')
            ->post('/super-admin/securite-comptes-emails/test-email')
            ->assertRedirect()
            ->assertSessionHas('success');

        Mail::assertSent(PlatformTestEmail::class, function (PlatformTestEmail $mail) use ($super) {
            return $mail->hasTo($super->email);
        });
    }
}
