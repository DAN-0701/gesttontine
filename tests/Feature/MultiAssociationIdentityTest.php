<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentityLinkService;
use App\Support\LoginIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Modules\Association\Models\MemberAccount;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class MultiAssociationIdentityTest extends TestCase
{
    use RefreshDatabase;

    private function createAssociation(string $nom): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => $nom,
            'statut' => 'en_activite',
        ]);
    }

    private function createMember(int $assocId, string $nom, string $prenom, string $email, string $tel, string $statut = 'actif', bool $enAttenteRattachement = false): Member
    {
        return Member::create([
            'association_id' => $assocId,
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'telephone' => $tel,
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => $statut === 'actif' ? 'actif' : 'desactive',
            'en_attente_rattachement' => $enAttenteRattachement,
        ]);
    }

    public function test_un_membre_peut_appartenir_a_trois_associations_avec_un_seul_compte_et_basculer_sans_deconnexion(): void
    {
        $assocA = $this->createAssociation('Tontine A');
        $assocB = $this->createAssociation('Tontine B');
        $assocC = $this->createAssociation('Tontine C');

        $mA = $this->createMember($assocA, 'Kouassi', 'Marc', 'marc@example.test', '+2250701010101');
        $mB = $this->createMember($assocB, 'Konan', 'Jean', 'marc@example.test', '+2250702020202');
        $mC = $this->createMember($assocC, 'Bamba', 'Paul', 'marc@example.test', '+2250703030303');

        $account = MemberAccount::create([
            'member_id' => $mA->id,
            'login' => 'marc@example.test',
            'password' => Hash::make('SecretPass123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        foreach ([[$assocA, $mA], [$assocB, $mB], [$assocC, $mC]] as [$aid, $m]) {
            DB::table('member_account_members')->insert([
                'member_account_id' => $account->id,
                'member_id' => $m->id,
                'association_id' => $aid,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $loginResp = $this->postJson('/login', [
            'email' => 'marc@example.test',
            'password' => 'SecretPass123!',
        ]);
        $loginResp->assertOk()->assertJsonPath('redirect', '/mes-associations');

        $this->actingAs($account, 'member')
            ->get('/mes-associations')
            ->assertOk();

        // Bascule vers Association B sans déconnexion
        $this->actingAs($account, 'member')
            ->post('/mes-associations/selectionner', [
                'association_id' => $assocB,
                'space' => 'membre',
            ])
            ->assertRedirect('/membre/dashboard');

        $resolved = app(ActiveMemberResolver::class)->resolve(LoginIdentity::fromMemberAccount($account), $assocB);
        $this->assertNotNull($resolved);
        $this->assertSame($mB->id, $resolved->id);
        $this->assertSame('Jean', $resolved->prenom);
    }

    public function test_code_dynamique_de_rattachement_est_valable_une_fois_et_echoue_si_revoque_ou_incorrect(): void
    {
        $assocA = $this->createAssociation('Assoc Alpha');
        $assocB = $this->createAssociation('Assoc Beta');

        $mA = $this->createMember($assocA, 'Yao', 'Aya', 'aya@example.test', '+2250704040404');
        $mB = $this->createMember($assocB, 'Yao', 'Aya', 'aya@example.test', '+2250704040405', 'actif', true);

        $account = MemberAccount::create([
            'member_id' => $mA->id,
            'login' => 'aya@example.test',
            'password' => Hash::make('SecretPass123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        DB::table('member_account_members')->insert([
            'member_account_id' => $account->id,
            'member_id' => $mA->id,
            'association_id' => $assocA,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($account, 'member')->post('/mes-associations/code')->assertRedirect();
        $code = session('identity.link_code');
        $this->assertNotEmpty($code);

        // Code incorrect refusé
        $this->actingAs($account, 'member')
            ->post('/mes-associations/rattacher', [
                'code' => 'FAUX-CODE',
                'member_id' => $mB->id,
                'current_password' => 'SecretPass123!',
            ])
            ->assertSessionHasErrors('code');

        // Rattachement valide
        $this->actingAs($account, 'member')
            ->post('/mes-associations/rattacher', [
                'code' => $code,
                'member_id' => $mB->id,
                'current_password' => 'SecretPass123!',
            ])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('member_account_members', [
            'member_account_id' => $account->id,
            'member_id' => $mB->id,
            'association_id' => $assocB,
            'actif' => true,
        ]);

        // Réutilisation du même code impossible
        $this->actingAs($account, 'member')
            ->post('/mes-associations/rattacher', [
                'code' => $code,
                'member_id' => $mB->id,
                'current_password' => 'SecretPass123!',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_regroupement_volontaire_des_comptes_desactive_le_secondaire_sans_affecter_les_fiches_membres(): void
    {
        Notification::fake();

        $assocA = $this->createAssociation('Assoc Un');
        $assocB = $this->createAssociation('Assoc Deux');

        $mA = $this->createMember($assocA, 'Diallo', 'Moussa', 'moussa.a@example.test', '+2250705050505');
        $mB = $this->createMember($assocB, 'Diallo', 'Moussa', 'moussa.b@example.test', '+2250706060606');

        $accountA = MemberAccount::create([
            'member_id' => $mA->id,
            'login' => 'moussa.a@example.test',
            'password' => Hash::make('SecretPassA1!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        $accountB = MemberAccount::create([
            'member_id' => $mB->id,
            'login' => 'moussa.b@example.test',
            'password' => Hash::make('SecretPassB1!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        DB::table('member_account_members')->insert([
            [
                'member_account_id' => $accountA->id,
                'member_id' => $mA->id,
                'association_id' => $assocA,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'member_account_id' => $accountB->id,
                'member_id' => $mB->id,
                'association_id' => $assocB,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $req = \Illuminate\Http\Request::create('/mes-associations/fusion', 'POST');
        $merge = app(IdentityLinkService::class)->startMerge(
            $req,
            LoginIdentity::fromMemberAccount($accountA),
            'moussa.b@example.test',
            'SecretPassB1!',
            'SecretPassA1!',
            'current'
        );

        $this->get('/mes-associations/fusion/confirmer/'.$merge['token'])->assertRedirect('/login');

        $accountB->refresh();
        $this->assertFalse($accountB->actif);

        // La fiche membre B reste active et rattachée au compte principal A
        $mB->refresh();
        $this->assertSame('actif', $mB->statut);
        $this->assertDatabaseHas('member_account_members', [
            'member_account_id' => $accountA->id,
            'member_id' => $mB->id,
            'association_id' => $assocB,
            'actif' => true,
        ]);
    }

    public function test_suspension_dans_une_association_ne_bloque_pas_les_autres_associations(): void
    {
        $assocA = $this->createAssociation('Assoc Active');
        $assocB = $this->createAssociation('Assoc Suspendue');

        $mA = $this->createMember($assocA, 'Traore', 'Ali', 'ali@example.test', '+2250707070707', 'actif');
        $mB = $this->createMember($assocB, 'Traore', 'Ali', 'ali@example.test', '+2250708080808', 'desactive');

        $account = MemberAccount::create([
            'member_id' => $mA->id,
            'login' => 'ali@example.test',
            'password' => Hash::make('SecretPass123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        DB::table('member_account_members')->insert([
            [
                'member_account_id' => $account->id,
                'member_id' => $mA->id,
                'association_id' => $assocA,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'member_account_id' => $account->id,
                'member_id' => $mB->id,
                'association_id' => $assocB,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Assoc A accessible
        $this->actingAs($account, 'member')
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');

        // Assoc B bloquée (membre désactivé localement)
        $this->actingAs($account, 'member')
            ->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertForbidden();
    }

    public function test_utilisateur_gestion_et_membre_simultanement_peut_basculer_entre_espaces_sans_deconnexion(): void
    {
        $assocA = $this->createAssociation('Assoc Gestion A');
        $assocB = $this->createAssociation('Assoc Membre B');

        $gestionRoleId = (int) DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', 'gestionnaire')
            ->value('id');
        $statutActifId = (int) DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', 'actif')
            ->value('id');

        $user = Users::create([
            'association_id' => $assocA,
            'role_id' => $gestionRoleId ?: null,
            'statut_id' => $statutActifId ?: null,
            'name' => 'Aminata Koné',
            'email' => 'aminata@example.test',
            'password' => Hash::make('SecretPass123!'),
            'role' => 'gestionnaire',
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        $memberA = $this->createMember($assocA, 'Koné', 'Aminata', 'aminata@example.test', '+2250709090901');
        $memberB = $this->createMember($assocB, 'Koné', 'Aminata', 'aminata@example.test', '+2250709090902');

        DB::table('member_account_members')->insert([
            [
                'user_id' => $user->id,
                'member_id' => $memberA->id,
                'association_id' => $assocA,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'user_id' => $user->id,
                'member_id' => $memberB->id,
                'association_id' => $assocB,
                'actif' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($user, 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');

        $this->actingAs($user, 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');

        $resolved = app(ActiveMemberResolver::class)->resolve(LoginIdentity::fromUser($user), $assocB);
        $this->assertNotNull($resolved);
        $this->assertSame($memberB->id, $resolved->id);
    }

    public function test_changement_email_de_connexion_protege_exige_confirmation(): void
    {
        Notification::fake();

        $assoc = $this->createAssociation('Assoc Email');
        $member = $this->createMember($assoc, 'Ballo', 'Oumar', 'oumar.old@example.test', '+2250710101010');

        $account = MemberAccount::create([
            'member_id' => $member->id,
            'login' => 'oumar.old@example.test',
            'password' => Hash::make('SecretPass123!'),
            'actif' => true,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);

        DB::table('member_account_members')->insert([
            'member_account_id' => $account->id,
            'member_id' => $member->id,
            'association_id' => $assoc,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $token = app(IdentityLinkService::class)->startEmailChange(
            request(),
            LoginIdentity::fromMemberAccount($account),
            'oumar.new@example.test',
            'SecretPass123!',
        );

        // L'email ne change pas avant confirmation
        $account->refresh();
        $this->assertSame('oumar.old@example.test', $account->login);

        $this->get('/mes-associations/email/confirmer/'.$token)
            ->assertRedirect('/login');

        $account->refresh();
        $this->assertSame('oumar.new@example.test', $account->login);
    }

    public function test_demo_accounts_seeder_est_idempotent_et_cree_les_comptes_attendus(): void
    {
        $this->seed(\Database\Seeders\DemoAccountsSeeder::class);
        $countAfterFirst = Users::withoutGlobalScopes()->count();

        $this->seed(\Database\Seeders\DemoAccountsSeeder::class);
        $countAfterSecond = Users::withoutGlobalScopes()->count();

        $this->assertSame($countAfterFirst, $countAfterSecond);
        $this->assertDatabaseHas('users', [
            'email' => 'superadmin.demo@gesttontine.local',
            'is_super_admin' => true,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'platform.demo@gesttontine.local',
            'role' => 'platform_admin',
            'is_super_admin' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'gestionnaire.demo@gesttontine.local',
            'role' => 'gestionnaire',
        ]);
        $this->assertDatabaseHas('users', [
            'email' => 'responsable.demo@gesttontine.local',
            'role' => 'responsable_operations',
        ]);
    }
}
