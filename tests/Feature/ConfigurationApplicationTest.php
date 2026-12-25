<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Modules\Association\Models\ParametrePlateforme;
use Tests\TestCase;

class ConfigurationApplicationTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): Users
    {
        return Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Administrateur',
            'email' => 'super-admin-config@example.test',
            'password' => bcrypt('secret'),
            'role' => 'super_admin',
        ]);
    }

    public function test_le_super_admin_peut_enregistrer_le_nom_et_le_logo_de_lapplication(): void
    {
        Storage::fake('public');

        $superAdmin = $this->superAdmin();

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/configuration-app', [
                'app_nom' => 'Ma Tontine',
                'logo' => UploadedFile::fake()->createWithContent(
                    'logo.png',
                    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8AAAwAB/wFb5mJvAAAAAElFTkSuQmCC'),
                ),
            ])
            ->assertRedirect();

        $this->assertSame('Ma Tontine', ParametrePlateforme::valeur('app_nom'));

        $logoPath = ParametrePlateforme::valeur('app_logo');

        $this->assertNotNull($logoPath);
        $this->assertStringStartsWith('app-branding/', $logoPath);
        Storage::disk('public')->assertExists($logoPath);

        $this->actingAs($superAdmin, 'web')
            ->get('/super-admin/configuration-app')
            ->assertInertia(fn (Assert $page) => $page
                ->component('SuperAdmin/ConfigurationApp/Index')
                ->where('appNom', 'Ma Tontine')
                ->where('appLogo', asset('storage/'.$logoPath))
            );
    }

    public function test_le_super_admin_peut_supprimer_le_logo_de_lapplication(): void
    {
        Storage::fake('public');

        $superAdmin = $this->superAdmin();
        $logoPath = 'app-branding/logo.png';
        Storage::disk('public')->put($logoPath, 'contenu');
        ParametrePlateforme::definir('app_logo', $logoPath);

        $this->actingAs($superAdmin, 'web')
            ->post('/super-admin/configuration-app', [
                'app_nom' => 'Ma Tontine',
                'remove_logo' => true,
            ])
            ->assertRedirect();

        $this->assertNull(ParametrePlateforme::valeur('app_logo'));
        Storage::disk('public')->assertMissing($logoPath);
    }
}
