<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Abonnement\Models\Abonnement;
use Modules\Abonnement\Models\AssociationAbonnement;
use Modules\Abonnement\Models\SouscriptionAbonnement;
use Modules\Association\Models\Association;
use Modules\Association\Models\CleAcces;
use Tests\TestCase;

class AssociationSubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    private function creerAbonnement(): Abonnement
    {
        return Abonnement::create([
            'nom' => 'Pack Test',
            'description' => 'Formule utilisée pour les tests du parcours.',
            'montant' => 10000,
            'duree_mois' => 3,
            'frais_gestion_cycle' => 500,
            'statut' => 'actif',
        ]);
    }

    public function test_la_creation_dune_association_commence_par_le_choix_de_labonnement(): void
    {
        $this->creerAbonnement();

        $this->get('/creer-association')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/ChoisirAbonnement')
                ->has('abonnements'));
    }

    public function test_le_formulaire_dassociation_reste_accessible_avec_une_cle_ou_en_mode_cle(): void
    {
        $this->get('/creer-association?mode=cle')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep1'));

        $this->get('/creer-association?cle=CLE-TEST-123')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/CreerAssociationStep1')
                ->where('clePrefill', 'CLE-TEST-123'));
    }

    public function test_achat_dun_abonnement_puis_creation_dassociation_active_le_pack(): void
    {
        $abonnement = $this->creerAbonnement();

        // 1. Souscription publique (paiement simulé en local/testing)
        $response = $this->postJson('/abonnements/souscrire', [
            'abonnement_id' => $abonnement->id,
            'nom' => 'Dupont',
            'prenom' => 'Jean',
            'email' => 'jean.dupont@example.test',
            'telephone' => '0700000000',
        ])->assertOk()->assertJson(['success' => true]);

        $reference = $response->json('reference');
        $souscription = SouscriptionAbonnement::where('reference_paiement', $reference)->firstOrFail();
        $this->assertSame('en_attente', $souscription->statut);

        // Le simulateur doit exposer le tarif réel de la formule : montant_paye
        // vaut 0 tant que le paiement n'est pas validé, mais l'abonnement porte
        // le montant à afficher (évite le « 0 FCFA »).
        $this->get("/abonnements/simulate/{$reference}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Landing/AbonnementSimulate')
                ->where('souscription.montant_paye', '0.00')
                ->where('souscription.abonnement.montant', '10000.00'));

        // 2. Validation du paiement simulé : une clé d'accès est attribuée
        $this->post("/abonnements/simulate/{$reference}", ['decision' => 'accepte'])
            ->assertRedirect(route('abonnements.resultat', ['reference' => $reference]));

        $souscription->refresh();
        $this->assertSame('paye', $souscription->statut);
        $this->assertNotNull($souscription->cle_acces_id);

        $cle = CleAcces::findOrFail($souscription->cle_acces_id);

        // 3. Création de l'association avec la clé reçue après paiement
        $this->post('/creer-association', [
            'nom' => 'Association Test Flow',
            'cle_acces' => $cle->cle,
        ])->assertRedirect();

        $association = Association::withoutGlobalScopes()
            ->where('nom', 'Association Test Flow')
            ->firstOrFail();

        $this->assertSame('en_activite', $association->statut);
        $this->assertSame('utilise', $cle->fresh()->statut);
        $this->assertSame($association->id, $cle->fresh()->association_id);

        $abonnementActif = AssociationAbonnement::where('association_id', $association->id)
            ->where('statut', 'actif')
            ->first();

        $this->assertNotNull($abonnementActif);
        $this->assertSame($abonnement->id, $abonnementActif->abonnement_id);
    }
}
