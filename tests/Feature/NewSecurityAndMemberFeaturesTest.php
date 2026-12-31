<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\LoginApprovalNotification;
use App\Services\PlatformSecuritySettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Association\Models\Association;
use Modules\Association\Models\Devise;
use Modules\Association\Models\Role;
use Modules\Association\Models\StatutMembre;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class NewSecurityAndMemberFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Test',
            'email' => 'super.otp.'.strtolower(Str::random(5)).'@example.test',
            'password' => Hash::make('Secret123!'),
            'role' => 'super_admin',
            'force_password_change' => false,
            'mfa_enabled' => true,
        ]);
    }

    public function test_mfa_uses_random_6_digit_code_and_rejects_wrong_code(): void
    {
        Notification::fake();
        $user = $this->createSuperAdmin();

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'Secret123!',
        ])->assertOk()
            ->assertJsonPath('mfa_required', true)
            ->assertJsonPath('redirect', '/mfa/verify');

        $code = null;
        Notification::assertSentOnDemand(LoginApprovalNotification::class, function ($notification) use (&$code) {
            $reflection = new \ReflectionProperty($notification, 'code');
            $reflection->setAccessible(true);
            $code = $reflection->getValue($notification);

            return preg_match('/^\d{6}$/', (string) $code) === 1;
        });

        $this->assertNotNull($code);

        // Mauvais code refusé
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post('/mfa/verify', ['code' => $wrong])
            ->assertSessionHasErrors('code');
        $this->assertGuest('web');

        // Bon code accepté => accès au tableau de bord
        $this->post('/mfa/verify', ['code' => $code])
            ->assertRedirect('/super-admin/dashboard');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_security_rate_limits_are_configurable_by_superadmin(): void
    {
        $super = $this->createSuperAdmin();

        $this->actingAs($super, 'web')
            ->withSession(['mfa.verified.web' => $super->id])
            ->post('/super-admin/securite-comptes-emails/limites', [
                'login_max_attempts' => 4,
                'password_forgot_max_attempts' => 2,
                'mfa_verify_max_attempts' => 6,
                'mfa_resend_max_attempts' => 2,
            ])->assertRedirect();

        $settings = app(PlatformSecuritySettingsService::class);
        $this->assertSame(4, $settings->limite('login_max_attempts'));
        $this->assertSame(2, $settings->limite('password_forgot_max_attempts'));
        $this->assertSame(6, $settings->limite('mfa_verify_max_attempts'));
        $this->assertSame(2, $settings->limite('mfa_resend_max_attempts'));
    }

    public function test_excel_template_contains_text_number_format_styles(): void
    {
        $assoc = Association::create(['nom' => 'Assoc Excel', 'statut' => 'en_activite']);
        $role = Role::withoutGlobalScopes()->whereNull('association_id')->where('nom', 'gestionnaire')->firstOrFail();
        $gest = Users::create([
            'association_id' => $assoc->id,
            'role_id' => $role->id,
            'name' => 'Gest Excel',
            'email' => 'gest.excel@example.test',
            'password' => Hash::make('Secret123!'),
            'role' => 'gestionnaire',
            'mfa_enabled' => false,
        ]);

        $response = $this->actingAs($gest, 'web')
            ->withSession(['mfa.verified.web' => $gest->id])
            ->get('/members/template');

        $response->assertOk();
        $zipPath = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($zipPath) === true);

        $styles = $zip->getFromName('xl/styles.xml');
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();

        $this->assertStringContainsString('numFmtId="49"', (string) $styles);
        $this->assertStringContainsString('style="1"', (string) $sheet);
        $this->assertStringContainsString('s="1" t="inlineStr"', (string) $sheet);
    }

    public function test_suspended_member_requires_motif_and_blocks_financial_operations(): void
    {
        $assoc = Association::create(['nom' => 'Assoc Susp', 'statut' => 'en_activite']);
        $role = Role::withoutGlobalScopes()->whereNull('association_id')->where('nom', 'gestionnaire')->firstOrFail();
        $gest = Users::create([
            'association_id' => $assoc->id,
            'role_id' => $role->id,
            'name' => 'Gest Susp',
            'email' => 'gest.susp@example.test',
            'password' => Hash::make('Secret123!'),
            'role' => 'gestionnaire',
            'mfa_enabled' => false,
        ]);

        $actifStatut = StatutMembre::withoutGlobalScopes()->firstOrCreate(
            ['code_statut' => 'actif', 'association_id' => null],
            ['description_statut' => 'Membre actif', 'actif' => true]
        );
        $suspenduStatut = StatutMembre::withoutGlobalScopes()->firstOrCreate(
            ['code_statut' => 'suspendu', 'association_id' => null],
            ['description_statut' => 'Membre suspendu', 'actif' => true]
        );

        $member = Member::create([
            'association_id' => $assoc->id,
            'nom' => 'Susp',
            'prenom' => 'Paul',
            'email' => 'paul.susp@example.test',
            'telephone' => '+2250700112299',
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'statut_id' => $actifStatut->id,
        ]);

        $this->actingAs($gest, 'web')
            ->withSession(['mfa.verified.web' => $gest->id]);

        // Suspension sans motif => refusée
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $suspenduStatut->id,
        ])->assertSessionHasErrors('motif_suspension');

        // Suspension avec motif => acceptée
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $suspenduStatut->id,
            'motif_suspension' => 'Impayés répétés',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Impayés répétés', $member->fresh()->motif_suspension);

        // Paiement manuel bloqué pour un membre suspendu
        $devise = Devise::withoutGlobalScopes()->firstOrCreate(
            ['code_devise' => 'XOF', 'association_id' => null],
            ['nom_devise' => 'Franc CFA', 'symbole' => 'FCFA', 'supporte_cinetpay' => true, 'statut' => 'actif']
        );
        $periodiciteId = DB::table('periodicites')->insertGetId([
            'association_id' => null,
            'code_periodicite' => 'MENS_'.Str::random(4),
            'description' => 'Mensuelle',
            'duree_jours' => 30,
            'duree_mois' => 1,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cycle = Cycle::create([
            'association_id' => $assoc->id,
            'libelle' => 'Cycle Susp',
            'periodicite_id' => $periodiciteId,
            'devise_id' => $devise->id,
            'devise_code' => 'XOF',
            'devise_symbole' => 'FCFA',
            'montant_cotisation' => 10000,
            'date_debut' => now()->toDateString(),
            'date_fin' => now()->addMonths(2)->toDateString(),
            'createur_id' => $gest->id,
            'statut' => 'actif',
        ]);
        $tour = Tours::create([
            'association_id' => $assoc->id,
            'cycle_id' => $cycle->id,
            'numero' => 1,
            'date_prevue' => now()->addDays(5)->toDateString(),
            'statut' => 'en_cours',
        ]);
        $cotisation = Cotisation::create([
            'association_id' => $assoc->id,
            'tour_id' => $tour->id,
            'membre_id' => $member->id,
            'montant_attendu' => 10000,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);

        $this->post('/paiements', [
            'cotisation_id' => $cotisation->id,
            'montant' => 5000,
        ])->assertSessionHas('error');
        $this->assertEquals(0.0, (float) $cotisation->fresh()->montant_paye);

        // Réactivation => notification envoyée au gestionnaire avec son nom
        $this->post("/members/{$member->id}/statut", [
            'statut_id' => $actifStatut->id,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('notifications', [
            'association_id' => $assoc->id,
            'user_id' => $gest->id,
            'type' => 'statut_membre',
        ]);
    }
}
