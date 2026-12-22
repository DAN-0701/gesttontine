<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Paramètres globaux de la plateforme (durée d'assistance, etc.)
        if (! Schema::hasTable('parametres_plateforme')) {
            Schema::create('parametres_plateforme', function (Blueprint $table) {
                $table->id();
                $table->string('cle')->unique();
                $table->text('valeur')->nullable();
                $table->timestamps();
            });
        }

        // Demandes d'assistance envoyées par un Super Administrateur.
        if (! Schema::hasTable('demandes_assistance')) {
            Schema::create('demandes_assistance', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('super_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('motif');
                $table->string('type_assistance', 30)->default('lecture_seule');
                $table->string('statut', 30)->default('en_attente');
                $table->timestamp('date_demande')->nullable();
                $table->timestamp('date_reponse')->nullable();
                $table->foreignId('repondu_par')->nullable()->constrained('users')->nullOnDelete();
                $table->text('commentaire_reponse')->nullable();
                $table->timestamps();

                $table->index(['association_id', 'statut']);
                $table->index(['super_admin_id', 'statut']);
            });
        }

        // Autorisations temporaires accordées par l'association.
        if (! Schema::hasTable('autorisations_assistance')) {
            Schema::create('autorisations_assistance', function (Blueprint $table) {
                $table->id();
                $table->foreignId('demande_assistance_id')->nullable()->constrained('demandes_assistance')->nullOnDelete();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('super_admin_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('type_assistance', 30)->default('lecture_seule');
                $table->timestamp('date_autorisation')->nullable();
                $table->timestamp('date_expiration')->nullable();
                $table->string('statut', 30)->default('active');
                $table->timestamp('date_revocation')->nullable();
                $table->foreignId('revoque_par')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('date_debut_utilisation')->nullable();
                $table->timestamp('date_fin_utilisation')->nullable();
                $table->timestamps();

                $table->index(['association_id', 'statut']);
                $table->index(['super_admin_id', 'statut']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('autorisations_assistance');
        Schema::dropIfExists('demandes_assistance');
        Schema::dropIfExists('parametres_plateforme');
    }
};
