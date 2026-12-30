<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Notifications\PasswordResetLinkNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\Devise;
use Modules\Association\Models\MoyenPaiement;
use Modules\Association\Models\Permission;
use Modules\Association\Models\Role;
use Modules\Cotisation\Models\Cotisation;
use Modules\Cotisation\Models\TransactionEnLigne;
use Modules\Cycle\Models\cycle as Cycle;
use Modules\Cycle\Models\Tours;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class ProgressiveSecurityRemediationTest extends TestCase
{
    use RefreshDatabase;

    private function createAssocAndUser(string $name, string $roleNom, string $email): array
    {
        $assoc = Association::create([
            'nom' => $name,
            'statut' => 'en_activite',
        ]);

        $role = Role::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('nom', $roleNom)
            ->firstOrFail();

        $user = Users::create([
            'association_id' => $assoc->id,
            'role_id' => $role->id,
            'name' => $roleNom.' '.$name,
            'email' => $email,
            'password' => Hash::make('Secret123!'),
            'role' => $roleNom,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        return [$assoc, $user];
    }

    private function createCycleWithCotisation(Association $assoc, Users $creator, float $montantAttendu = 20000): array
    {
        $devise = Devise::withoutGlobalScopes()->firstOrCreate(
            ['code_devise' => 'XOF', 'association_id' => null],
            ['nom_devise' => 'Franc CFA', 'symbole' => 'FCFA', 'supporte_cinetpay' => true, 'statut' => 'actif']
        );

        $member = Member::create([
            'association_id' => $assoc->id,
            'nom' => 'Test',
            'prenom' => 'Membre',
            'email' => 'membre.'.Str::random(6).'@example.test',
            'telephone' => '+22507'.random_int(10000000, 99999999),
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
        ]);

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
            'libelle' => 'Cycle '.Str::random(5),
            'periodicite_id' => $periodiciteId,
            'devise_id' => $devise->id,
            'devise_code' => 'XOF',
            'devise_symbole' => 'FCFA',
            'montant_cotisation' => $montantAttendu,
            'date_debut' => now()->toDateString(),
            'date_fin' => now()->addMonths(3)->toDateString(),
            'createur_id' => $creator->id,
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
            'montant_attendu' => $montantAttendu,
            'montant_paye' => 0,
            'statut' => 'en_attente',
        ]);

        return [$cycle, $tour, $member, $cotisation];
    }

    public function test_phase1_administration_controller_blocks_cross_association_and_self_edit(): void
    {
        [$assocA, $gestA] = $this->createAssocAndUser('Assoc A', 'gestionnaire', 'gest.a@example.test');
        [$assocB, $userB] = $this->createAssocAndUser('Assoc B', 'tresorier', 'tres.b@example.test');
        $perm = Permission::withoutGlobalScopes()->firstOrCreate(
            ['nom' => 'voir_membres', 'association_id' => null],
            ['description' => 'Voir membres']
        );

        // Gestionnaire A ne peut pas modifier un utilisateur de B
        $this->actingAs($gestA, 'web')
            ->post('/api/v1/administrations/permissions', [
                'user_id' => $userB->id,
                'permission_id' => $perm->id,
                'autorise' => false,
            ])
            ->assertForbidden();

        // Gestionnaire A ne peut pas réinitialiser un utilisateur de B
        $this->actingAs($gestA, 'web')
            ->post('/api/v1/administrations/permissions/reset', [
                'user_id' => $userB->id,
                'permission_id' => $perm->id,
            ])
            ->assertForbidden();

        // Gestionnaire A ne peut pas modifier ses propres permissions
        $this->actingAs($gestA, 'web')
            ->post('/api/v1/administrations/permissions', [
                'user_id' => $gestA->id,
                'permission_id' => $perm->id,
                'autorise' => true,
            ])
            ->assertForbidden();

        // Gestionnaire A peut modifier un utilisateur de SA propre association et association_id est enregistré
        $tresA = Users::create([
            'association_id' => $assocA->id,
            'role_id' => $userB->role_id,
            'name' => 'Tresorier A',
            'email' => 'tres.a@example.test',
            'password' => Hash::make('Secret123!'),
            'role' => 'tresorier',
            'mfa_enabled' => false,
        ]);

        $this->actingAs($gestA, 'web')
            ->post('/api/v1/administrations/permissions', [
                'user_id' => $tresA->id,
                'permission_id' => $perm->id,
                'autorise' => true,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('user_permissions', [
            'user_id' => $tresA->id,
            'permission_id' => $perm->id,
            'association_id' => $assocA->id,
            'autorise' => true,
        ]);
    }

    public function test_phase2_password_reset_link_preserves_current_password_and_is_single_use(): void
    {
        Notification::fake();

        [, $user] = $this->createAssocAndUser('Assoc Reset', 'gestionnaire', 'reset.sec@example.test');
        $oldHash = $user->password;

        // 1. Demande de réinitialisation : le mot de passe actuel reste INCHANGÉ
        $this->postJson('/password/forgot', ['email' => $user->email])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame($oldHash, $user->fresh()->password);
        $this->assertFalse((bool) $user->fresh()->force_password_change);

        $record = DB::table('password_reset_tokens')->where('email', $user->email)->first();
        $this->assertNotNull($record);

        // 2. Récupérer le token envoyé dans la notification
        $plainToken = null;
        Notification::assertSentOnDemand(PasswordResetLinkNotification::class, function ($notification) use (&$plainToken) {
            $mail = $notification->toMail((object) []);
            if (preg_match('#/reinitialiser-mot-de-passe/([^?]+)#', $mail->actionUrl, $m)) {
                $plainToken = urldecode($m[1]);
            }

            return true;
        });
        $this->assertNotEmpty($plainToken);

        // 3. Jeton invalide refusé
        $this->post('/reinitialiser-mot-de-passe', [
            'email' => $user->email,
            'token' => 'wrong-token',
            'password' => 'NewSecure123!',
            'password_confirmation' => 'NewSecure123!',
        ])->assertSessionHasErrors('token');

        // 4. Jeton valide accepté + rotation remember_token
        $oldRemember = $user->remember_token;
        $this->post('/reinitialiser-mot-de-passe', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'NewSecure123!',
            'password_confirmation' => 'NewSecure123!',
        ])->assertRedirect(route('login'));

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('NewSecure123!', $fresh->password));
        $this->assertNotSame($oldRemember, $fresh->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);

        // 5. Réutilisation du jeton refusée
        $this->post('/reinitialiser-mot-de-passe', [
            'email' => $user->email,
            'token' => $plainToken,
            'password' => 'AnotherSec123!',
            'password_confirmation' => 'AnotherSec123!',
        ])->assertSessionHasErrors('token');
    }

    public function test_phase2_update_change_required_demands_old_password_when_not_forced(): void
    {
        [, $user] = $this->createAssocAndUser('Assoc Pwd', 'gestionnaire', 'pwd.guard@example.test');
        $this->actingAs($user, 'web');

        $this->post('/mot-de-passe-obligatoire', [
            'password' => 'NewStrong123!',
            'password_confirmation' => 'NewStrong123!',
        ])->assertSessionHasErrors('old_password');

        // Première connexion (force_password_change = true) reste fonctionnelle sans old_password
        $user->forceFill(['force_password_change' => true, 'temporary_password_expires_at' => now()->addHour()])->save();
        $this->post('/mot-de-passe-obligatoire', [
            'password' => 'NewStrong123!',
            'password_confirmation' => 'NewStrong123!',
        ])->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NewStrong123!', $user->fresh()->password));
    }

    public function test_phase3_subscription_requires_exact_amount_and_non_empty_currency(): void
    {
        config([
            'services.cinetpay.apikey' => 'test_key',
            'services.cinetpay.site_id' => 'test_site',
            'services.cinetpay.secret_key' => 'test_secret',
            'services.cinetpay.currency' => 'XOF',
        ]);

        $plan = Abonnement::create([
            'nom' => 'Pack Exact',
            'montant' => 15000,
            'duree_mois' => 1,
            'frais_gestion_cycle' => 0,
            'statut' => 'actif',
        ]);

        foreach (['over' => [15001, 'XOF'], 'under' => [14999, 'XOF'], 'empty_curr' => [15000, ''], 'wrong_curr' => [15000, 'USD']] as $case => [$amount, $currency]) {
            $ref = 'SUB_EXACT_'.strtoupper($case);
            $sub = SouscriptionAbonnement::create([
                'abonnement_id' => $plan->id,
                'nom' => 'Client',
                'prenom' => 'Test',
                'email' => "client.{$case}@example.test",
                'telephone' => '+2250700000000',
                'montant_paye' => 0,
                'reference_paiement' => $ref,
                'statut' => 'en_attente',
                'date_souscription' => now(),
            ]);

            Http::fake([
                'https://api-checkout.cinetpay.com/v2/payment/check' => Http::response([
                    'code' => '00',
                    'data' => ['status' => 'ACCEPTED', 'amount' => $amount, 'currency' => $currency],
                ], 200),
            ]);

            $sig = hash_hmac('sha256', $ref, 'test_secret');
            $this->postJson('/api/abonnements/webhook', ['cpm_trans_id' => $ref], ['x-token' => $sig])
                ->assertStatus(422);
            $this->assertSame('en_attente', $sub->fresh()->statut, "Case {$case} should be rejected");
        }
    }

    public function test_phase3_cotisation_allows_successive_partials_and_rejects_overpayment_zero_and_negative(): void
    {
        [$assoc, $gest] = $this->createAssocAndUser('Assoc Cotis', 'gestionnaire', 'cotis.sec@example.test');
        [$cycle, , , $cotisation] = $this->createCycleWithCotisation($assoc, $gest, 20000);

        $this->actingAs($gest, 'web');

        // 0 et négatif refusés
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 0])->assertSessionHasErrors('montant');
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => -500])->assertSessionHasErrors('montant');

        // Versements successifs : 5000 + 8000 + 7000 = 20000
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 5000])->assertSessionHasNoErrors();
        $this->assertEquals(5000.0, (float) $cotisation->fresh()->montant_paye);
        $this->assertSame('partielle', $cotisation->fresh()->statut);

        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 8000])->assertSessionHasNoErrors();
        $this->assertEquals(13000.0, (float) $cotisation->fresh()->montant_paye);

        // 7001 dépasse le reste dû (7000) => refusé
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 7001])->assertSessionHasErrors('montant');

        // Solde exact 7000 => accepté
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 7000])->assertSessionHasNoErrors();
        $this->assertEquals(20000.0, (float) $cotisation->fresh()->montant_paye);
        $this->assertSame('payee', $cotisation->fresh()->statut);

        // Paiement supplémentaire après solde intégral => refusé
        $this->post('/paiements', ['cotisation_id' => $cotisation->id, 'montant' => 100])->assertSessionHasErrors('montant');
    }

    public function test_phase3_online_payment_marks_transaction_a_regulariser_if_balance_changed(): void
    {
        config([
            'services.cinetpay.apikey' => 'test_key',
            'services.cinetpay.site_id' => 'test_site',
            'services.cinetpay.secret_key' => 'test_secret',
            'services.cinetpay.currency' => 'XOF',
        ]);

        [$assoc, $gest] = $this->createAssocAndUser('Assoc Online', 'gestionnaire', 'online.sec@example.test');
        [$cycle, , $member, $cotisation] = $this->createCycleWithCotisation($assoc, $gest, 15000);

        $moyen = MoyenPaiement::withoutGlobalScopes()->create([
            'association_id' => null,
            'code_paiement' => 'TEST_CP_'.Str::random(4),
            'nom_paiement' => 'Mobile Money Test',
            'type_paiement' => 'en_ligne',
            'fournisseur' => 'cinetpay',
            'est_global' => true,
            'statut' => 'actif',
        ]);

        $txId = 'TXN_REG_001';
        $tx = TransactionEnLigne::create([
            'association_id' => $assoc->id,
            'transaction_id' => $txId,
            'gateway' => 'cinetpay',
            'moyen_paiement_id' => $moyen->id,
            'member_id' => $member->id,
            'cycle_id' => $cycle->id,
            'type_objet' => 'cotisation',
            'cotisation_ids' => [$cotisation->id],
            'montant' => 10000,
            'devise' => 'XOF',
            'statut' => 'en_attente',
        ]);

        // Entre l'initiation et la confirmation, 8000 ont déjà été payés => reste 7000 < 10000
        $cotisation->update(['montant_paye' => 8000, 'statut' => 'partielle']);

        Http::fake([
            'https://api-checkout.cinetpay.com/v2/payment/check' => Http::response([
                'code' => '00',
                'data' => ['status' => 'ACCEPTED', 'amount' => 10000, 'currency' => 'XOF'],
            ], 200),
        ]);

        $sig = hash_hmac('sha256', $txId, 'test_secret');
        $this->postJson('/api/paiement-en-ligne/webhook', ['cpm_trans_id' => $txId], ['x-token' => $sig])
            ->assertOk();

        // Aucun dépassement comptable et la transaction est conservée pour régularisation
        $freshTx = $tx->fresh();
        $this->assertEquals(8000.0, (float) $cotisation->fresh()->montant_paye);
        $this->assertSame('en_attente', $freshTx->statut);
        $this->assertTrue((bool) ($freshTx->metadata['a_regulariser'] ?? false));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'paiement_en_ligne_a_regulariser',
            'model_id' => $tx->id,
        ]);
    }

    public function test_phase4_api_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/cotisations')->assertUnauthorized();
        $this->getJson('/api/v1/administrations')->assertUnauthorized();
        $this->getJson('/api/v1/abonnements')->assertUnauthorized();
        $this->getJson('/api/v1/associations')->assertUnauthorized();
    }
}
