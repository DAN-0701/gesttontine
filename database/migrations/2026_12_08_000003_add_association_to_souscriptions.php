<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Lien entre une souscription payée et une association existante
        if (Schema::hasTable('souscriptions_abonnement') && ! Schema::hasColumn('souscriptions_abonnement', 'association_id')) {
            Schema::table('souscriptions_abonnement', function (Blueprint $table) {
                $table->foreignId('association_id')
                    ->nullable()
                    ->after('abonnement_id')
                    ->constrained('associations')
                    ->nullOnDelete();
            });
        }

        // Traçabilité des changements de formule (montée / descente / renouvellement)
        if (Schema::hasTable('association_abonnements')) {
            if (! Schema::hasColumn('association_abonnements', 'type_changement')) {
                Schema::table('association_abonnements', function (Blueprint $table) {
                    $table->string('type_changement', 30)->nullable()->after('statut');
                });
            }

            if (! Schema::hasColumn('association_abonnements', 'ancien_abonnement_id')) {
                Schema::table('association_abonnements', function (Blueprint $table) {
                    $table->foreignId('ancien_abonnement_id')
                        ->nullable()
                        ->after('type_changement')
                        ->constrained('abonnements')
                        ->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('association_abonnements')) {
            if (Schema::hasColumn('association_abonnements', 'ancien_abonnement_id')) {
                Schema::table('association_abonnements', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('ancien_abonnement_id');
                });
            }

            if (Schema::hasColumn('association_abonnements', 'type_changement')) {
                Schema::table('association_abonnements', function (Blueprint $table) {
                    $table->dropColumn('type_changement');
                });
            }
        }

        if (Schema::hasTable('souscriptions_abonnement') && Schema::hasColumn('souscriptions_abonnement', 'association_id')) {
            Schema::table('souscriptions_abonnement', function (Blueprint $table) {
                $table->dropConstrainedForeignId('association_id');
            });
        }
    }
};
