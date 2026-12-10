<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Association\Models\Association;
use Modules\Association\Models\CleAcces;
use Tests\TestCase;

class CleAccesChiffrementTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_cle_est_stockee_chiffree_et_jamais_en_clair(): void
    {
        $cle = CleAcces::create([
            'cle' => 'TONTINE-TEST-0001-2026',
            'statut' => 'non_utilise',
        ]);

        $ligne = DB::table('cles_acces')->where('id', $cle->id)->first();

        $this->assertNull($ligne->cle, 'La colonne en clair doit rester vide.');
        $this->assertNotEmpty($ligne->cle_chiffree);
        $this->assertNotSame('TONTINE-TEST-0001-2026', $ligne->cle_chiffree);
        $this->assertSame(hash('sha256', 'TONTINE-TEST-0001-2026'), $ligne->cle_hash);

        // La clé reste réaffichable en clair depuis le chiffrement.
        $this->assertSame('TONTINE-TEST-0001-2026', $cle->fresh()->cle);
    }

    public function test_la_recherche_par_hash_retrouve_la_bonne_cle(): void
    {
        $cle = CleAcces::create([
            'cle' => 'TONTINE-RETROUVER-2026',
            'statut' => 'non_utilise',
        ]);

        $this->assertSame($cle->id, CleAcces::findByCle('TONTINE-RETROUVER-2026')?->id);
        $this->assertNull(CleAcces::findByCle('TONTINE-INEXISTANTE-2026'));
        $this->assertNull(CleAcces::where('cle', 'TONTINE-RETROUVER-2026')->first());
    }

    public function test_l_inscription_retrouve_la_cle_par_son_hash(): void
    {
        $cle = CleAcces::create([
            'cle' => 'TONTINE-INSCRIPTION-2026',
            'statut' => 'non_utilise',
        ]);

        $response = $this->post('/creer-association', [
            'nom' => 'Association Cle Hash',
            'cle_acces' => 'TONTINE-INSCRIPTION-2026',
        ]);

        $association = Association::withoutGlobalScopes()->where('nom', 'Association Cle Hash')->first();

        $this->assertNotNull($association);
        $response->assertRedirect(route('association.step2', ['association' => $association->id]));

        $cle->refresh();
        $this->assertSame('utilise', $cle->statut);
        $this->assertSame($association->id, $cle->association_id);
    }

    public function test_une_cle_invalide_est_refusee(): void
    {
        $this->post('/creer-association', [
            'nom' => 'Association Cle Invalide',
            'cle_acces' => 'CLE-QUI-N-EXISTE-PAS',
        ])->assertSessionHasErrors('cle_acces');

        $this->assertNull(
            Association::withoutGlobalScopes()->where('nom', 'Association Cle Invalide')->first()
        );
    }
}
