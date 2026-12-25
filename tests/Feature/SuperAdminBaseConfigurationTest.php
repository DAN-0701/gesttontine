<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\ParametrePenalite;
use Modules\Association\Models\Periodicite;
use Modules\Association\Models\StatutMembre;
use Modules\Association\Models\StatutUser;
use Modules\Association\Models\TypePieceIdentite;
use Tests\TestCase;

class SuperAdminBaseConfigurationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Administrateur',
            'email' => 'super-admin-base-config@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    public function test_la_page_configuration_expose_le_catalogue_global_de_penalites(): void
    {
        $this->actingAs($this->superAdmin(), 'web')
            ->get('/super-admin/parametres')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/Parametres/Index')
                ->has('parametresPenalites'));
    }

    public function test_le_superadmin_ne_voit_que_le_statut_global_si_une_association_utilise_le_meme_code(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association au statut similaire',
            'statut' => 'en_activite',
        ]);
        $globalStatusId = DB::table('statuts_membres')->insertGetId([
            'association_id' => null,
            'code_statut' => 'statut_similaire',
            'description_statut' => 'Statut de la plateforme',
            'est_defaut' => true,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('statuts_membres')->insert([
            'association_id' => $associationId,
            'code_statut' => 'statut_similaire',
            'description_statut' => 'Statut de l’association',
            'est_defaut' => false,
            'actif' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($this->superAdmin(), 'web')
            ->get('/super-admin/parametres/statuts-membres')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('statutsMembres', function ($statuts) use ($globalStatusId) {
                    $similaires = collect($statuts)
                        ->filter(fn ($statut) => data_get($statut, 'code_statut') === 'statut_similaire');

                    return $similaires->count() === 1
                        && (int) data_get($similaires->first(), 'id') === $globalStatusId
                        && data_get($similaires->first(), 'association_id') === null;
                }));
    }

    public function test_le_tableau_superadmin_des_types_de_pieces_n_affiche_pas_les_types_locaux(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association avec types personnalisés',
            'statut' => 'en_activite',
        ]);
        $codePiecePartage = 'PIECE_PARTAGEE_TEST';
        $globalPieceId = DB::table('types_pieces_identite')->insertGetId([
            'association_id' => null,
            'code_piece' => $codePiecePartage,
            'nom_piece' => 'Type global',
            'statut' => true,
        ]);
        $localPiecePartageeId = DB::table('types_pieces_identite')->insertGetId([
            'association_id' => $associationId,
            'code_piece' => $codePiecePartage,
            'nom_piece' => 'Copie locale désactivée',
            'statut' => false,
        ]);
        $localPieceId = DB::table('types_pieces_identite')->insertGetId([
            'association_id' => $associationId,
            'code_piece' => 'PIECE_LOCALE_TEST',
            'nom_piece' => 'Type propre à l’association',
            'statut' => true,
        ]);

        $this->actingAs($this->superAdmin(), 'web')
            ->get('/super-admin/types-pieces')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/TypesPieces/Index')
                ->where('pieces', function ($pieces) use ($globalPieceId, $localPiecePartageeId, $localPieceId) {
                    $ids = collect($pieces)->pluck('id')->map(fn ($id) => (int) $id);

                    return $ids->contains($globalPieceId)
                        && ! $ids->contains($localPiecePartageeId)
                        && ! $ids->contains($localPieceId);
                }));
    }

    public function test_les_sous_menus_de_configuration_ouvrent_leur_referentiel(): void
    {
        $superAdmin = $this->superAdmin();

        foreach (['penalites', 'statuts-membres', 'statuts-utilisateurs', 'periodicites'] as $section) {
            $this->actingAs($superAdmin, 'web')
                ->get("/super-admin/parametres/{$section}")
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('SuperAdmin/Parametres/Index')
                    ->where('activeSection', $section));
        }
    }

    public function test_les_messages_de_changement_de_statut_global_sont_correctement_encodes(): void
    {
        $superAdmin = $this->superAdmin();
        $statutMembre = StatutMembre::withoutEvents(fn () => StatutMembre::create([
            'association_id' => null,
            'code_statut' => 'actif_test',
            'description_statut' => 'Statut actif',
            'est_defaut' => true,
            'actif' => true,
        ]));
        $statutUser = StatutUser::withoutEvents(fn () => StatutUser::create([
            'association_id' => null,
            'code_statut' => 'actif_test',
            'description_statut' => 'Utilisateur actif',
            'est_defaut' => true,
            'actif' => true,
        ]));
        $periodicite = Periodicite::withoutEvents(fn () => Periodicite::create([
            'association_id' => null,
            'code_periodicite' => 'mensuelle_test',
            'description' => 'Chaque mois',
            'duree_jours' => 30,
            'duree_mois' => 1,
            'est_defaut' => true,
            'actif' => true,
        ]));

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/statuts-membres/{$statutMembre->id}/toggle")
            ->assertSessionHas('success', 'Statut membre global désactivé.');
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/statuts-utilisateurs/{$statutUser->id}/toggle")
            ->assertSessionHas('success', 'Statut utilisateur global désactivé.');
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/periodicites/{$periodicite->id}/toggle")
            ->assertSessionHas('success', 'Périodicité globale désactivée.');
    }

    public function test_le_superadmin_peut_creer_et_modifier_les_statuts_globaux_sans_changer_leur_code(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/parametres/statuts-membres', [
                'code_statut' => 'En_Attente',
                'description_statut' => 'Membre en attente',
            ])
            ->assertRedirect();

        $statutMembre = StatutMembre::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('code_statut', 'en_attente')
            ->firstOrFail();
        $this->assertTrue($statutMembre->actif);

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/statuts-membres/{$statutMembre->id}", [
                'description_statut' => 'Adhésion en attente',
                'code_statut' => 'nouveau_code',
            ])
            ->assertRedirect();

        $this->assertSame('en_attente', $statutMembre->fresh()->code_statut);
        $this->assertSame('Adhésion en attente', $statutMembre->fresh()->description_statut);

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/parametres/statuts-utilisateurs', [
                'code_statut' => 'a_verifier',
                'description_statut' => 'Compte à vérifier',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('statuts_users', [
            'association_id' => null,
            'code_statut' => 'a_verifier',
            'description_statut' => 'Compte à vérifier',
            'actif' => true,
        ]);
    }

    public function test_le_superadmin_peut_ajuster_les_durees_des_periodicites_globales(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/parametres/periodicites', [
                'code_periodicite' => 'bimensuelle',
                'description' => 'Deux fois par mois',
                'duree_jours' => 15,
                'duree_mois' => 0,
            ])
            ->assertRedirect();

        $periodicite = Periodicite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('code_periodicite', 'bimensuelle')
            ->firstOrFail();

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/periodicites/{$periodicite->id}", [
                'description' => 'Tous les quinze jours',
                'duree_jours' => 14,
                'duree_mois' => 0,
                'code_periodicite' => 'nouveau_code',
            ])
            ->assertRedirect();

        $this->assertSame('bimensuelle', $periodicite->fresh()->code_periodicite);
        $this->assertSame(14, $periodicite->fresh()->duree_jours);
        $this->assertSame('Tous les quinze jours', $periodicite->fresh()->description);
    }

    public function test_le_superadmin_peut_gerer_le_catalogue_global_de_penalites(): void
    {
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/parametres/penalites', [
                'categorie' => 'action',
                'code' => 'FRAIS_TEST',
                'nom' => 'Frais de test',
                'description' => 'Action de pénalité de test',
                'unite_valeur' => 'FCFA',
                'autorise_automatique' => false,
                'autorise_manuelle' => true,
            ])
            ->assertRedirect();

        $parametre = ParametrePenalite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('categorie', 'action')
            ->where('code', 'FRAIS_TEST')
            ->firstOrFail();

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/penalites/{$parametre->id}", [
                'nom' => 'Frais révisés',
                'description' => 'Description révisée',
                'unite_valeur' => '%',
                'autorise_automatique' => true,
                'autorise_manuelle' => false,
                'code' => 'AUTRE_CODE',
                'categorie' => 'condition',
            ])
            ->assertRedirect();

        $this->assertSame('FRAIS_TEST', $parametre->fresh()->code);
        $this->assertSame('action', $parametre->fresh()->categorie);
        $this->assertSame('Frais révisés', $parametre->fresh()->nom);
        $this->assertTrue($parametre->fresh()->autorise_automatique);
        $this->assertFalse($parametre->fresh()->autorise_manuelle);

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/penalites/{$parametre->id}/toggle")
            ->assertRedirect();
        $this->assertFalse($parametre->fresh()->actif);
    }

    public function test_les_creations_globales_restent_globales_meme_en_contexte_d_association(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association de contexte',
            'statut' => 'en_activite',
        ]);
        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')->withSession(['active_association_id' => $associationId])
            ->post('/super-admin/parametres/statuts-membres', [
                'code_statut' => 'global_contextuel',
                'description_statut' => 'Statut global',
            ])
            ->assertRedirect();

        $this->actingAs($superAdmin, 'web')->withSession(['active_association_id' => $associationId])
            ->post('/super-admin/types-pieces', [
                'code_piece' => 'DOC_GLOBAL_TEST',
                'nom_piece' => 'Document global test',
            ])
            ->assertRedirect();

        $typePiece = TypePieceIdentite::withoutGlobalScopes()
            ->whereNull('association_id')
            ->where('code_piece', 'DOC_GLOBAL_TEST')
            ->firstOrFail();
        $this->actingAs($superAdmin, 'web')->withSession(['active_association_id' => $associationId])
            ->post("/super-admin/types-pieces/{$typePiece->id}", [
                'nom_piece' => 'Document global modifié',
                'description' => 'Description actualisée',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('statuts_membres', [
            'association_id' => null,
            'code_statut' => 'global_contextuel',
        ]);
        $this->assertDatabaseHas('types_pieces_identite', [
            'association_id' => null,
            'code_piece' => 'DOC_GLOBAL_TEST',
            'nom_piece' => 'Document global modifié',
        ]);
    }

    public function test_les_endpoints_superadmin_ne_modifient_pas_les_referentiels_locaux(): void
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association locale',
            'statut' => 'en_activite',
        ]);
        $superAdmin = $this->superAdmin();
        $statut = StatutMembre::create([
            'association_id' => $associationId,
            'code_statut' => 'local',
            'description_statut' => 'Statut local',
            'est_defaut' => false,
            'actif' => true,
        ]);
        $parametre = ParametrePenalite::create([
            'association_id' => $associationId,
            'categorie' => 'action',
            'code' => 'LOCAL',
            'nom' => 'Pénalité locale',
            'autorise_automatique' => false,
            'autorise_manuelle' => true,
            'actif' => true,
        ]);
        $piece = TypePieceIdentite::create([
            'association_id' => $associationId,
            'code_piece' => 'LOCAL_DOC',
            'nom_piece' => 'Pièce locale',
            'statut' => true,
        ]);

        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/statuts-membres/{$statut->id}", [
                'description_statut' => 'Modification interdite',
            ])
            ->assertNotFound();
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/parametres/penalites/{$parametre->id}/toggle")
            ->assertNotFound();
        $this->actingAs($superAdmin, 'web')
            ->post("/super-admin/types-pieces/{$piece->id}", ['nom_piece' => 'Modification interdite'])
            ->assertForbidden();

        $this->assertSame('Statut local', $statut->fresh()->description_statut);
        $this->assertTrue($parametre->fresh()->actif);
    }
}
