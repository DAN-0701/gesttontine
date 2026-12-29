<?php

namespace Tests\Feature;

use App\Models\Users;
use App\Services\ActiveMemberResolver;
use App\Services\IdentitySpaceService;
use App\Support\AccountStatus;
use App\Support\LoginIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Members\Models\members as Member;
use Tests\TestCase;

class UserMultiAssociationPermissionsTest extends TestCase
{
    use RefreshDatabase;

    private static ?string $motDePasseHache = null;

    private function creerAssociation(string $nom, string $statut = 'en_activite'): int
    {
        return (int) DB::table('associations')->insertGetId([
            'nom' => $nom,
            'statut' => $statut,
        ]);
    }

    private function creerUtilisateur(
        int $associationId,
        ?int $roleId,
        string $roleLegacy,
        string $email,
        ?int $statutId = null
    ): Users {
        self::$motDePasseHache ??= Hash::make('AncienMotDePasse123!');

        return Users::create([
            'association_id' => $associationId,
            'role_id' => $roleId,
            'statut_id' => $statutId ?? AccountStatus::resolveUserStatutId(null, AccountStatus::ACTIF),
            'name' => 'Utilisateur Multi Association',
            'email' => $email,
            'password' => self::$motDePasseHache,
            'role' => $roleLegacy,
            'force_password_change' => false,
            'mfa_enabled' => false,
        ]);
    }

    private function permissionId(string $nom): int
    {
        $id = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', $nom)
            ->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('permissions')->insertGetId([
            'association_id' => null,
            'nom' => $nom,
            'description' => $nom,
            'groupe' => 'association',
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function idRoleGlobal(string $nom): int
    {
        $id = DB::table('roles')
            ->whereNull('association_id')
            ->where('nom', $nom)
            ->value('id');

        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('roles')->insertGetId([
            'association_id' => null,
            'nom' => $nom,
            'description' => $nom,
            'statut' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function creerRoleLocal(int $associationId, string $nom, array $permissions, bool $statut = true): int
    {
        $roleId = (int) DB::table('roles')->insertGetId([
            'association_id' => $associationId,
            'nom' => $nom,
            'description' => $nom,
            'statut' => $statut,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ($permissions as $permissionNom) {
            DB::table('roles_permissions')->insert([
                'role_id' => $roleId,
                'permission_id' => $this->permissionId($permissionNom),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $roleId;
    }

    private function creerMembership(
        int $userId,
        int $associationId,
        ?int $roleId,
        ?int $statutId = null,
        bool $actif = true
    ): void {
        DB::table('user_association_memberships')->insert([
            'user_id' => $userId,
            'association_id' => $associationId,
            'role_id' => $roleId,
            'statut_id' => $statutId ?? AccountStatus::resolveUserStatutId(null, AccountStatus::ACTIF),
            'actif' => $actif,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function creerFicheMembre(int $associationId, string $nom, string $prenom, string $email): int
    {
        return (int) DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => $nom,
            'prenom' => $prenom,
            'email' => $email,
            'telephone' => '+22507000000'.random_int(10, 99),
            'adresse' => 'Abidjan',
            'date_adhesion' => now()->toDateString(),
            'statut' => 'actif',
            'en_attente_rattachement' => false,
        ]);
    }

    private function relierFicheMembre(int $memberId, Users $user): void
    {
        app(ActiveMemberResolver::class)->link($memberId, LoginIdentity::fromUser($user));
    }

    private function idStatutDesactive(): int
    {
        $id = DB::table('statuts_users')->where('code_statut', 'desactive')->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('statuts_users')->insertGetId([
            'association_id' => null,
            'code_statut' => 'desactive',
            'description_statut' => 'Compte désactivé',
            'actif' => true,
            'est_defaut' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function planAbonnementId(): int
    {
        $id = DB::table('abonnements')->value('id');
        if ($id !== null) {
            return (int) $id;
        }

        return (int) DB::table('abonnements')->insertGetId([
            'nom' => 'Pack Test Multi',
            'description' => 'Formule de test',
            'montant' => 10000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_role_et_permissions_sont_isoles_entre_association_primaire_et_secondaire(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Isolation');
        $assocB = $this->creerAssociation('Assoc Beta Isolation');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');

        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'isolation.roles@example.test');
        $roleAuditeurB = $this->creerRoleLocal($assocB, 'auditeur', ['voir_membres']);
        $this->creerMembership($user->id, $assocB, $roleAuditeurB);

        $this->actingAs($user, 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('canViewCycles', true)
                ->where('auth.user.home_path', '/dashboard')
                ->where('auth.user.is_association_admin', true)
                ->where('auth.user.effective_association_id', $assocA));

        $this->get('/membres')->assertOk();
        $this->get('/cycles')->assertOk();

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/membres');

        $this->assertSame($assocB, (int) session('active_association_id'));
        $this->assertSame('gestion', session('active_space'));

        $this->get('/membres')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membres/Index')
                ->where('auth.user.home_path', '/membres')
                ->where('auth.user.is_association_admin', false)
                ->where('auth.user.effective_association_id', $assocB));

        $this->get('/cycles')->assertForbidden();

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('canViewCycles', false));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/cycles')->assertOk();
    }

    public function test_role_legacy_et_role_de_base_ne_sont_pas_herites_en_association_secondaire(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Legacy');
        $assocB = $this->creerAssociation('Assoc Beta Legacy');

        // Cas 1 : users.role legacy « tresorier » sans role_id dynamique ne donne rien en B.
        $tresorier = $this->creerUtilisateur($assocA, null, 'tresorier', 'legacy.tresorier@example.test');
        $roleMembresB = $this->creerRoleLocal($assocB, 'lecteur_membres', ['voir_membres']);
        $this->creerMembership($tresorier->id, $assocB, $roleMembresB);

        $this->actingAs($tresorier, 'web')
            ->withSession(['mfa.verified.web' => $tresorier->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/cycles');
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canViewCycles', true));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/membres');
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewCycles', false)
                ->where('auth.user.is_association_admin', false));

        // Cas 2 : users.role = « gestionnaire » et role_id de A, avec membership B role_id = null.
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');
        $gestionnaire = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'legacy.gestionnaire@example.test');
        $this->creerMembership($gestionnaire->id, $assocB, null);

        $this->actingAs($gestionnaire, 'web')
            ->withSession(['mfa.verified.web' => $gestionnaire->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canViewCycles', true)
                ->where('auth.user.is_association_admin', true));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');

        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('canViewCycles', false)
                ->where('auth.user.is_association_admin', false));

        $this->get('/membres')->assertForbidden();
        $this->get('/cycles')->assertForbidden();
    }

    public function test_overrides_user_permissions_respectent_leur_portee_association(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Overrides');
        $assocB = $this->creerAssociation('Assoc Beta Overrides');

        $roleA = $this->creerRoleLocal($assocA, 'operateur_local_a', ['voir_cotisations']);
        $roleB = $this->creerRoleLocal($assocB, 'operateur_local_b', ['voir_cotisations']);

        $user = $this->creerUtilisateur($assocA, $roleA, 'auditeur', 'overrides.user@example.test');
        $this->creerMembership($user->id, $assocB, $roleB);

        $permCotisations = $this->permissionId('voir_cotisations');
        $permCycles = $this->permissionId('voir_cycles');

        $this->actingAs($user, 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/cotisations');
        $this->get('/cotisations')->assertOk();

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/cotisations');
        $this->get('/cotisations')->assertOk();

        // 1. autorise=false scopé à A retire en A uniquement, pas en B.
        $overrideId = (int) DB::table('user_permissions')->insertGetId([
            'association_id' => $assocA,
            'user_id' => $user->id,
            'permission_id' => $permCotisations,
            'autorise' => false,
            'locked_by_superadmin' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/cotisations')->assertForbidden();

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/cotisations');
        $this->get('/cotisations')->assertOk();

        // 2. association_id=null s'applique aux deux associations (l'override l'emporte sur le rôle B).
        DB::table('user_permissions')->where('id', $overrideId)->update([
            'association_id' => null,
            'updated_at' => now(),
        ]);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/cotisations')->assertForbidden();

        // 3. autorise=true scopé à B accorde en B uniquement (rôle A ne possède pas voir_cycles).
        DB::table('user_permissions')->where('id', $overrideId)->delete();
        DB::table('user_permissions')->insert([
            'association_id' => $assocB,
            'user_id' => $user->id,
            'permission_id' => $permCycles,
            'autorise' => true,
            'locked_by_superadmin' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/cotisations');
        $this->get('/cycles')->assertForbidden();

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/cycles');
        $this->get('/cycles')->assertOk();
    }

    public function test_bascules_entre_gestion_a_gestion_b_et_membre_b(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Bascules');
        $assocB = $this->creerAssociation('Assoc Beta Bascules');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');

        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'bascules.user@example.test');
        $roleAuditeurB = $this->creerRoleLocal($assocB, 'auditeur_bascule', ['voir_membres']);
        $this->creerMembership($user->id, $assocB, $roleAuditeurB);

        $memberA = $this->creerFicheMembre($assocA, 'Koné', 'Bascule', 'bascules.user@example.test');
        $memberB = $this->creerFicheMembre($assocB, 'Koné', 'Bascule', 'bascules.user@example.test');
        $this->relierFicheMembre($memberA, $user);
        $this->relierFicheMembre($memberB, $user);

        $this->actingAs($user, 'web')->withSession(['mfa.verified.web' => $user->id]);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Dashboard'));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/membres');
        $this->get('/membres')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Membres/Index'));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');

        $this->assertSame('membre', session('active_space'));
        $this->assertSame($assocB, (int) session('active_association_id'));
        $this->assertSame($assocB, (int) session(ActiveMemberResolver::SESSION_KEY));

        $this->get('/membre/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Membre/Dashboard'));

        $this->assertAuthenticatedAs($user, 'web');

        // Le sélecteur liste A (gestion + membre) et B (gestion + membre) tant que tout est actif.
        $this->get('/mes-associations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Identite/MesAssociations')
                ->has('spaces', 4)
                ->where('spaces', fn ($spaces) => collect($spaces)
                    ->map(fn ($s) => $s['association_id'].':'.$s['space'])
                    ->sort()
                    ->values()
                    ->all() === [
                        $assocA.':gestion',
                        $assocA.':membre',
                        $assocB.':gestion',
                        $assocB.':membre',
                    ]));
    }

    public function test_mes_associations_exclut_gestion_b_au_statut_local_desactive_mais_garde_membre_b(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Statuts');
        $assocB = $this->creerAssociation('Assoc Beta Statuts');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');

        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'statuts.locaux@example.test');
        $roleAuditeurB = $this->creerRoleLocal($assocB, 'auditeur_statuts', ['voir_membres']);
        $this->creerMembership($user->id, $assocB, $roleAuditeurB, $this->idStatutDesactive());

        $memberB = $this->creerFicheMembre($assocB, 'Statut', 'MembreB', 'statuts.locaux@example.test');
        $this->relierFicheMembre($memberB, $user);

        $this->actingAs($user, 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');

        $this->get('/mes-associations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Identite/MesAssociations')
                ->has('spaces', 2)
                ->where('spaces.0.association_id', $assocA)
                ->where('spaces.0.space', 'gestion')
                ->where('spaces.1.association_id', $assocB)
                ->where('spaces.1.space', 'membre'));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertForbidden();

        // Le refus n'a pas altéré le contexte A encore valide.
        $this->assertSame($assocA, (int) session('active_association_id'));
        $this->assertSame('gestion', session('active_space'));
        $this->get('/dashboard')->assertOk();
    }

    public function test_refus_403_des_bascules_vers_des_cibles_non_autorisees(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Refus');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');
        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'refus.bascules@example.test');
        $statutActifId = AccountStatus::resolveUserStatutId(null, AccountStatus::ACTIF);

        // Association non rattachée.
        $assocNonRattachee = $this->creerAssociation('Assoc Gamma Non Rattachee');

        // Membership inactif.
        $assocInactive = $this->creerAssociation('Assoc Delta Membership Inactif');
        $roleLocalInactif = $this->creerRoleLocal($assocInactive, 'auditeur_local_inactif', ['voir_membres']);
        $this->creerMembership($user->id, $assocInactive, $roleLocalInactif, $statutActifId, false);

        // Association suspendue.
        $assocSuspendue = $this->creerAssociation('Assoc Epsilon Suspendue', 'suspendue');
        $roleLocalSuspendue = $this->creerRoleLocal($assocSuspendue, 'auditeur_local_suspendue', ['voir_membres']);
        $this->creerMembership($user->id, $assocSuspendue, $roleLocalSuspendue, $statutActifId);

        // Abonnement expiré.
        $assocExpiree = $this->creerAssociation('Assoc Zeta Abonnement Expire');
        $roleLocalExpiree = $this->creerRoleLocal($assocExpiree, 'auditeur_local_expiree', ['voir_membres']);
        $this->creerMembership($user->id, $assocExpiree, $roleLocalExpiree, $statutActifId);
        DB::table('association_abonnements')->insert([
            'association_id' => $assocExpiree,
            'abonnement_id' => $this->planAbonnementId(),
            'date_debut' => today()->subMonths(4)->toDateString(),
            'date_fin' => today()->subDays(1)->toDateString(),
            'statut' => 'expire',
            'type_changement' => 'souscription',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Rôle local désactivé (roles.statut = false).
        $assocRoleInactif = $this->creerAssociation('Assoc Eta Role Statut False');
        $roleDesactive = $this->creerRoleLocal($assocRoleInactif, 'role_local_desactive', ['voir_membres'], false);
        $this->creerMembership($user->id, $assocRoleInactif, $roleDesactive, $statutActifId);

        // Rôle global désactivé pour cette association via association_role_settings.actif = false.
        $assocSettingRole = $this->creerAssociation('Assoc Theta Role Setting Inactif');
        $roleTresorierGlobal = $this->idRoleGlobal('tresorier');
        $this->creerMembership($user->id, $assocSettingRole, $roleTresorierGlobal, $statutActifId);
        DB::table('association_role_settings')->insert([
            'association_id' => $assocSettingRole,
            'role_id' => $roleTresorierGlobal,
            'actif' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $ciblesInterdites = [
            [$assocNonRattachee, 'gestion'],
            [$assocNonRattachee, 'membre'],
            [$assocInactive, 'gestion'],
            [$assocSuspendue, 'gestion'],
            [$assocSuspendue, 'membre'],
            [$assocExpiree, 'gestion'],
            [$assocExpiree, 'membre'],
            [$assocRoleInactif, 'gestion'],
            [$assocSettingRole, 'gestion'],
        ];

        $this->actingAs($user, 'web')
            ->withSession([
                'mfa.verified.web' => $user->id,
                'active_association_id' => $assocA,
                'active_space' => 'gestion',
            ]);

        foreach ($ciblesInterdites as [$cibleId, $espace]) {
            $this->post('/mes-associations/selectionner', [
                'association_id' => $cibleId,
                'space' => $espace,
            ])->assertForbidden();

            $this->assertAuthenticatedAs($user, 'web');
            $this->assertSame($assocA, (int) session('active_association_id'));
        }
    }

    public function test_statut_global_desactive_non_contourne_par_statut_local_actif_en_b(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Statut Global');
        $assocB = $this->creerAssociation('Assoc Beta Statut Global');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');
        $statutActifId = AccountStatus::resolveUserStatutId(null, AccountStatus::ACTIF);
        $statutDesactiveId = $this->idStatutDesactive();

        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'statut.global@example.test', $statutDesactiveId);
        $roleLocalB = $this->creerRoleLocal($assocB, 'gestionnaire_local_b', ['voir_membres']);
        $this->creerMembership($user->id, $assocB, $roleLocalB, $statutActifId, true);

        $this->assertFalse(
            app(IdentitySpaceService::class)->canManage(LoginIdentity::fromUser($user->fresh()), $assocB)
        );

        $this->actingAs($user->fresh(), 'web')
            ->withSession(['mfa.verified.web' => $user->id])
            ->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/login');

        $this->assertGuest('web');
    }

    public function test_espace_membre_dun_users_expose_le_bon_contexte_et_isole_la_gestion_et_les_recus(): void
    {
        $assocA = $this->creerAssociation('Assoc Alpha Espace Membre');
        $assocB = $this->creerAssociation('Assoc Beta Espace Membre');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');

        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'users.espace.membre@example.test');
        $roleGestionB = $this->creerRoleLocal($assocB, 'gestionnaire_assoc_b_mem', ['voir_membres', 'voir_cycles']);
        $this->creerMembership($user->id, $assocB, $roleGestionB);

        $memberA = $this->creerFicheMembre($assocA, 'Alpha', 'MembreA', 'users.espace.membre@example.test');
        $memberB = $this->creerFicheMembre($assocB, 'Beta', 'MembreB', 'users.espace.membre@example.test');
        $autreMembreB = $this->creerFicheMembre($assocB, 'Autre', 'MembreB', 'autre.membre.b@example.test');
        $this->relierFicheMembre($memberA, $user);
        $this->relierFicheMembre($memberB, $user);

        [$paiementA, $paiementB, $paiementAutreB] = $this->creerPaiementsPourRecus($assocA, $assocB, $user->id, $memberA, $memberB, $autreMembreB);

        DB::table('notifications')->insert([
            [
                'association_id' => $assocB,
                'user_id' => null,
                'member_id' => $memberB,
                'type' => 'info',
                'titre' => 'Notification membre B',
                'message' => 'Visible dans espace membre B',
                'lue' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'association_id' => $assocB,
                'user_id' => $user->id,
                'member_id' => null,
                'type' => 'gestion',
                'titre' => 'Notification gestion personnelle B',
                'message' => 'Adressée au gestionnaire utilisateur',
                'lue' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'association_id' => $assocA,
                'user_id' => null,
                'member_id' => $memberA,
                'type' => 'info',
                'titre' => 'Notification membre A',
                'message' => 'Appartient à A',
                'lue' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->actingAs($user, 'web')->withSession(['mfa.verified.web' => $user->id]);

        // Bascule dans un autre espace (gestion B, rôle non admin avec voir_cycles) pour prouver qu'aucune fiche de A ne fuit en espace membre B.
        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'gestion'])
            ->assertRedirect('/cycles');
        $this->get('/cycles')->assertOk();

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');

        $this->get('/membre/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membre/Dashboard')
                ->where('auth.user', null)
                ->where('auth.member.member_id', $memberB)
                ->where('auth.member.association_id', $assocB)
                ->where('auth.member.association_nom', 'Assoc Beta Espace Membre')
                ->where('identitySpaces.active_association_id', $assocB)
                ->where('identitySpaces.active_space', 'membre'));

        $this->get('/membre/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profil/Index')
                ->where('memberMode', true)
                ->where('profil.association_nom', 'Assoc Beta Espace Membre'));

        // Les routes de gestion restent bloquées tant qu'on est en espace membre.
        $this->get('/dashboard')->assertForbidden();
        $this->get('/membres')->assertForbidden();
        $this->get("/paiements/{$paiementB}/recu")->assertForbidden();

        // Reçus du portail membre : le sien uniquement (même pas celui d'un autre membre de B).
        $this->get("/membre/paiements/{$paiementB}/recu")
            ->assertOk()
            ->assertSee('Cycle reçus B', false);
        $this->get("/membre/paiements/{$paiementAutreB}/recu")->assertForbidden();
        $this->get("/membre/paiements/{$paiementA}/recu")->assertForbidden();

        // Notifications : uniquement celles de B destinées aux membres (user_id null) ;
        // jamais la notification personnelle de gestion de l'utilisateur ni celles de A.
        $notifResponse = $this->getJson('/notifications')->assertOk();
        $notifsRetournees = collect($notifResponse->json('notifications') ?? []);
        $titresNotifs = $notifsRetournees->pluck('titre');
        $this->assertTrue($titresNotifs->contains('Notification membre B'));
        $this->assertFalse($titresNotifs->contains('Notification gestion personnelle B'));
        $this->assertFalse($titresNotifs->contains('Notification membre A'));

        $idsRetournes = $notifsRetournees->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertNotEmpty($idsRetournes);
        $horsScope = DB::table('notifications')
            ->whereIn('id', $idsRetournes)
            ->where(fn ($q) => $q->where('association_id', '!=', $assocB)->orWhereNotNull('user_id'))
            ->count();
        $this->assertSame(0, $horsScope);

        // Changement de mot de passe : met à jour le compte Users sans le déconnecter.
        $this->post('/membre/profil/password', [
            'old_password' => 'AncienMotDePasse123!',
            'password' => 'NouveauMotDePasse456!',
            'password_confirmation' => 'NouveauMotDePasse456!',
        ])->assertSessionHasNoErrors();

        $this->assertAuthenticatedAs($user->fresh(), 'web');
        $this->assertTrue(Hash::check('NouveauMotDePasse456!', $user->fresh()->password));

        // Depuis /mes-associations, l'utilisateur peut rebasculer en gestion A.
        $this->get('/mes-associations')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Identite/MesAssociations'));

        $this->post('/mes-associations/selectionner', ['association_id' => $assocA, 'space' => 'gestion'])
            ->assertRedirect('/dashboard');
        $this->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('auth.user.email', 'users.espace.membre@example.test')
                ->where('auth.member', null));
    }

    public function test_contexte_membre_devenu_invalide_nettoie_la_session_sans_deconnecter_web(): void
    {
        // Cas 1 : fiche membre B désactivée alors qu'il existe une fiche membre active en A (pas de repli sur A).
        $assocA = $this->creerAssociation('Assoc Alpha Nettoyage');
        $assocB = $this->creerAssociation('Assoc Beta Nettoyage');
        $roleGestionnaireGlobalId = $this->idRoleGlobal('gestionnaire');
        $user = $this->creerUtilisateur($assocA, $roleGestionnaireGlobalId, 'gestionnaire', 'nettoyage.contexte@example.test');

        $memberA = $this->creerFicheMembre($assocA, 'Fiche', 'Alpha', 'nettoyage.contexte@example.test');
        $memberB = $this->creerFicheMembre($assocB, 'Fiche', 'Beta', 'nettoyage.contexte@example.test');
        $this->relierFicheMembre($memberA, $user);
        $this->relierFicheMembre($memberB, $user);

        $this->actingAs($user, 'web')->withSession(['mfa.verified.web' => $user->id]);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');

        DB::table('members')->where('id', $memberB)->update(['statut' => 'desactive']);

        $this->get('/membre/dashboard')
            ->assertRedirect('/mes-associations')
            ->assertSessionMissing('active_space')
            ->assertSessionMissing('active_association_id')
            ->assertSessionMissing(ActiveMemberResolver::SESSION_KEY);

        $this->assertAuthenticatedAs($user, 'web');

        // Cas 2 : association B suspendue alors que l'utilisateur est en espace membre B.
        DB::table('members')->where('id', $memberB)->update(['statut' => 'actif']);

        $this->post('/mes-associations/selectionner', ['association_id' => $assocB, 'space' => 'membre'])
            ->assertRedirect('/membre/dashboard');
        $this->get('/membre/dashboard')->assertOk();

        DB::table('associations')->where('id', $assocB)->update(['statut' => 'suspendue']);

        $this->get('/membre/dashboard')
            ->assertRedirect('/mes-associations')
            ->assertSessionMissing('active_space')
            ->assertSessionMissing('active_association_id')
            ->assertSessionMissing(ActiveMemberResolver::SESSION_KEY);

        $this->assertAuthenticatedAs($user, 'web');

        // La fiche A existe toujours mais n'a pas été sélectionnée automatiquement.
        $this->assertNotNull(Member::withoutGlobalScopes()->find($memberA));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function creerPaiementsPourRecus(
        int $assocA,
        int $assocB,
        int $adminUserId,
        int $memberA,
        int $memberB,
        int $autreMembreB
    ): array {
        $cycleA = (int) DB::table('cycles')->insertGetId([
            'association_id' => $assocA,
            'libelle' => 'Cycle reçus A',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $adminUserId,
        ]);
        $cycleB = (int) DB::table('cycles')->insertGetId([
            'association_id' => $assocB,
            'libelle' => 'Cycle reçus B',
            'montant_cotisation' => 10000,
            'periodicite' => 'mensuelle',
            'date_debut' => '2026-01-01',
            'date_fin' => '2026-12-31',
            'statut' => 'actif',
            'createur_id' => $adminUserId,
        ]);

        $tourA = (int) DB::table('tours')->insertGetId([
            'cycle_id' => $cycleA,
            'numero' => 1,
            'date_prevue' => '2026-02-01',
            'statut' => 'ouvert',
        ]);
        $tourB = (int) DB::table('tours')->insertGetId([
            'cycle_id' => $cycleB,
            'numero' => 1,
            'date_prevue' => '2026-02-01',
            'statut' => 'ouvert',
        ]);

        $paiements = [];
        foreach ([[$assocA, $tourA, $memberA], [$assocB, $tourB, $memberB], [$assocB, $tourB, $autreMembreB]] as [$assocId, $tourId, $membreId]) {
            $cotisationId = (int) DB::table('cotisations')->insertGetId([
                'association_id' => $assocId,
                'tour_id' => $tourId,
                'membre_id' => $membreId,
                'montant_attendu' => 10000,
                'montant_paye' => 4000,
                'statut' => 'couverte_par_caution',
            ]);
            $paiements[] = (int) DB::table('paiements')->insertGetId([
                'association_id' => $assocId,
                'cotisation_id' => $cotisationId,
                'montant' => 4000,
                'date_paiement' => '2026-02-01',
                'mode' => 'Espèces',
                'reference' => 'REF-'.uniqid(),
                'type_paiement' => 'anticipe_partiel',
            ]);
        }

        return $paiements;
    }
}
