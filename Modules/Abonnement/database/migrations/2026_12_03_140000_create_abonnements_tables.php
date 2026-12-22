<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Table abonnements
        if (!Schema::hasTable('abonnements')) {
            Schema::create('abonnements', function (Blueprint $table) {
                $table->id();
                $table->string('nom', 120);
                $table->text('description')->nullable();
                $table->decimal('montant', 15, 2);
                $table->integer('duree_mois')->default(1);
                $table->decimal('frais_gestion_cycle', 15, 2)->default(0);
                $table->enum('statut', ['actif', 'inactif'])->default('actif');
                $table->timestamps();
            });

            // Seed des 3 formules d'abonnement par défaut
            DB::table('abonnements')->insert([
                [
                    'nom'                 => 'Pack Découverte',
                    'description'         => 'Idéal pour démarrer votre première association de tontine en ligne.',
                    'montant'             => 10000,
                    'duree_mois'          => 1,
                    'frais_gestion_cycle' => 500,
                    'statut'              => 'actif',
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ],
                [
                    'nom'                 => 'Pack Standard',
                    'description'         => 'La formule équilibrée pour les associations actives avec frais de gestion réduits.',
                    'montant'             => 25000,
                    'duree_mois'          => 3,
                    'frais_gestion_cycle' => 250,
                    'statut'              => 'actif',
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ],
                [
                    'nom'                 => 'Pack Premium',
                    'description'         => 'Accès annuel complet avec 0 FCFA de frais de gestion sur tous vos cycles.',
                    'montant'             => 50000,
                    'duree_mois'          => 12,
                    'frais_gestion_cycle' => 0,
                    'statut'              => 'actif',
                    'created_at'          => now(),
                    'updated_at'          => now(),
                ],
            ]);
        }

        // 2. Table souscriptions_abonnement
        if (!Schema::hasTable('souscriptions_abonnement')) {
            Schema::create('souscriptions_abonnement', function (Blueprint $table) {
                $table->id();
                $table->foreignId('abonnement_id')->constrained('abonnements')->cascadeOnDelete();
                $table->string('nom', 120)->nullable();
                $table->string('prenom', 120)->nullable();
                $table->string('email', 190);
                $table->string('telephone', 30)->nullable();
                $table->decimal('montant_paye', 15, 2)->default(0);
                $table->string('reference_paiement', 100)->unique()->nullable();
                $table->foreignId('cle_acces_id')->nullable()->constrained('cles_acces')->nullOnDelete();
                $table->enum('statut', ['en_attente', 'paye', 'annule'])->default('en_attente');
                $table->timestamp('date_souscription')->nullable();
                $table->timestamps();
            });
        }

        // 3. Table association_abonnements
        if (!Schema::hasTable('association_abonnements')) {
            Schema::create('association_abonnements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('abonnement_id')->constrained('abonnements')->cascadeOnDelete();
                $table->date('date_debut');
                $table->date('date_fin');
                $table->enum('statut', ['actif', 'expire', 'suspendu'])->default('actif');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('association_abonnements');
        Schema::dropIfExists('souscriptions_abonnement');
        Schema::dropIfExists('abonnements');
    }
};
