<?php

namespace Tests\Feature;

use App\Models\Users;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_http_security_headers_are_present_on_responses(): void
    {
        $response = $this->get('/');

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
    }

    public function test_svg_logo_upload_is_rejected(): void
    {
        Storage::fake('public');

        $superAdmin = Users::create([
            'association_id' => null,
            'is_super_admin' => true,
            'name' => 'Super Admin Security',
            'email' => 'super.hardening@example.test',
            'password' => bcrypt('Secret123!'),
            'role' => 'super_admin',
        ]);

        $svg = UploadedFile::fake()->createWithContent(
            'evil.svg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'
        );

        $response = $this->actingAs($superAdmin, 'web')->post('/super-admin/configuration-app', [
            'app_nom' => 'GestTontine Test',
            'logo' => $svg,
        ]);

        $response->assertSessionHasErrors('logo');
    }
}
