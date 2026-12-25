<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\MemberAccount;
use Tests\TestCase;

class MemberAuthContextTest extends TestCase
{
    use RefreshDatabase;

    private function creerCompteMembre(): MemberAccount
    {
        $associationId = DB::table('associations')->insertGetId([
            'nom' => 'Association Membre',
            'statut' => 'en_activite',
        ]);

        $memberId = DB::table('members')->insertGetId([
            'association_id' => $associationId,
            'nom' => 'Blaise',
            'prenom' => 'Pascal',
            'email' => 'pascal@example.test',
            'telephone' => '0102232526',
            'adresse' => 'Marcory',
            'date_adhesion' => '2026-01-01',
            'statut' => 'actif',
        ]);

        return MemberAccount::create([
            'member_id' => $memberId,
            'login' => 'pascal@example.test',
            'password' => 'MotDePasse123!',
            'actif' => true,
        ]);
    }

    /**
     * Sur les routes membres, le middleware `auth:member` fait de « member »
     * le guard par défaut. Les props Inertia doivent malgré tout exposer le
     * compte membre, et jamais un pseudo utilisateur plateforme (qui
     * apparaissait comme « Super Administrateur » et renvoyait vers /profil).
     */
    public function test_une_session_membre_n_expose_pas_de_compte_plateforme(): void
    {
        $compte = $this->creerCompteMembre();

        $this->actingAs($compte, 'member')
            ->get('/membre/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membre/Dashboard')
                ->where('auth.user', null)
                ->where('auth.member.id', $compte->id)
                ->where('auth.member.name', 'Pascal Blaise')
            );
    }

    public function test_l_historique_des_paiements_membre_accepte_les_filtres_de_recherche(): void
    {
        $compte = $this->creerCompteMembre();

        $this->actingAs($compte, 'member')
            ->get('/membre/paiements?search=TEST&date_debut=2026-01-01&montant_min=100')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Membre/Paiements/Index')
                ->where('filters.search', 'TEST')
                ->where('filters.date_debut', '2026-01-01')
                ->where('filters.montant_min', '100')
                ->has('cycles')
            );
    }

    public function test_le_profil_membre_utilise_le_meme_modele_que_les_comptes_plateforme(): void
    {
        $compte = $this->creerCompteMembre();

        $this->actingAs($compte, 'member')
            ->get('/membre/profil')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Profil/Index')
                ->where('memberMode', true)
                ->where('updateUrl', '/membre/profil')
                ->where('passwordUrl', '/membre/profil/password')
                ->where('profil.name', 'Pascal Blaise')
                ->where('profil.role', 'Membre')
                ->where('profil.telephone', '0102232526')
            );
    }

    public function test_un_membre_peut_modifier_ses_informations_depuis_son_profil(): void
    {
        $compte = $this->creerCompteMembre();

        $this->actingAs($compte, 'member')
            ->post('/membre/profil', [
                'nom' => 'Blaise',
                'prenom' => 'Pascal',
                'telephone' => '+2250700000000',
                'adresse' => 'Cocody',
            ])
            ->assertRedirect();

        $this->assertSame('+2250700000000', $compte->member->fresh()->telephone);
        $this->assertSame('Cocody', $compte->member->fresh()->adresse);
    }

    public function test_un_membre_peut_changer_son_mot_de_passe_avec_l_ancien_mot_de_passe(): void
    {
        Notification::fake();
        $compte = $this->creerCompteMembre();
        $compte->update(['mfa_enabled' => true]);

        $this->actingAs($compte, 'member')
            ->post('/membre/profil/password', [
                'old_password' => 'MotDePasse123!',
                'password' => 'NouveauMotDePasse456!',
                'password_confirmation' => 'NouveauMotDePasse456!',
            ])
            ->assertRedirect()
            ->assertSessionHas('success', 'Votre mot de passe a été modifié avec succès.');

        $this->assertTrue(Hash::check('NouveauMotDePasse456!', $compte->fresh()->password));
        $this->assertAuthenticatedAs($compte, 'member');
        Notification::assertNothingSent();
    }

    public function test_un_membre_ne_peut_pas_changer_son_mot_de_passe_avec_un_mauvais_ancien_mot_de_passe(): void
    {
        $compte = $this->creerCompteMembre();

        $this->actingAs($compte, 'member')
            ->post('/membre/profil/password', [
                'old_password' => 'MauvaisMotDePasse!',
                'password' => 'NouveauMotDePasse456!',
                'password_confirmation' => 'NouveauMotDePasse456!',
            ])
            ->assertSessionHasErrors('old_password');

        $this->assertTrue(Hash::check('MotDePasse123!', $compte->fresh()->password));
    }
}
