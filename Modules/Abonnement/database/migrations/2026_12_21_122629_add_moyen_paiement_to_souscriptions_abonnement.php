<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('souscriptions_abonnement') && ! Schema::hasColumn('souscriptions_abonnement', 'moyen_paiement_id')) {
            Schema::table('souscriptions_abonnement', function (Blueprint $table) {
                $table->foreignId('moyen_paiement_id')
                    ->nullable()
                    ->after('abonnement_id')
                    ->constrained('moyens_paiement')
                    ->nullOnDelete();
            });
        }

        // Moyen "Main en main" pour les paiements d'abonnement en personne (superadmin).
        if (Schema::hasTable('moyens_paiement')) {
            $exists = DB::table('moyens_paiement')
                ->whereNull('association_id')
                ->where('code_paiement', 'MAIN_EN_MAIN')
                ->exists();

            if (! $exists) {
                DB::table('moyens_paiement')->insert([
                    'association_id' => null,
                    'code_paiement' => 'MAIN_EN_MAIN',
                    'nom_paiement' => 'Main en main',
                    'description' => 'Paiement en main propre (en personne).',
                    'type_paiement' => 'manuel',
                    'fournisseur' => 'manuel',
                    'est_global' => true,
                    'statut' => 'actif',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('souscriptions_abonnement') && Schema::hasColumn('souscriptions_abonnement', 'moyen_paiement_id')) {
            Schema::table('souscriptions_abonnement', function (Blueprint $table) {
                $table->dropConstrainedForeignId('moyen_paiement_id');
            });
        }

        if (Schema::hasTable('moyens_paiement')) {
            DB::table('moyens_paiement')
                ->whereNull('association_id')
                ->where('code_paiement', 'MAIN_EN_MAIN')
                ->delete();
        }
    }
};
