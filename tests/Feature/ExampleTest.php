<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        // La page d'accueil dépend de la base de données ; le endpoint de santé
        // permet de vérifier que l'application démarre sans dépendance externe.
        $response = $this->get('/up');

        $response->assertStatus(200);
    }
}
