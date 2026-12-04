<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Adapte la table des pénalités au moteur dynamique :
     * - sanctions non financières (montant et cotisation facultatifs)
     * - traçabilité de l'application et de l'annulation
     * - idempotence des applications automatiques.
     */
    public function up(): void
    {
        if (!Schema::hasTable('penalites')) {
            return;
        }

        Schema::table('penalites', function (Blueprint $table) {
            if (!Schema::hasColumn('penalites', 'applique_par')) {
                $table->foreignId('applique_par')->nullable()->after('traite_par')
                    ->constrained('users')->nullOnDelete();
            }
            if (!Schema::hasColumn('penalites', 'commentaire_application')) {
                $table->text('commentaire_application')->nullable()->after('applique_par');
            }
            if (!Schema::hasColumn('penalites', 'date_fin')) {
                $table->date('date_fin')->nullable()->after('date_paiement');
            }
            if (!Schema::hasColumn('penalites', 'cle_idempotence')) {
                $table->string('cle_idempotence', 191)->nullable()->unique('penalites_cle_idempotence_unique');
            }
        });

        Schema::table('penalites', function (Blueprint $table) {
            $table->unsignedBigInteger('cotisation_id')->nullable()->change();
            $table->decimal('montant', 12, 2)->nullable()->change();
            $table->string('statut', 30)->default('due')->change();
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('penalites')) {
            return;
        }

        Schema::table('penalites', function (Blueprint $table) {
            $table->unsignedBigInteger('cotisation_id')->nullable(false)->change();
            $table->decimal('montant', 12, 2)->nullable(false)->change();
            $table->string('statut', 30)->default('due')->change();

            if (Schema::hasColumn('penalites', 'cle_idempotence')) {
                $table->dropUnique('penalites_cle_idempotence_unique');
                $table->dropColumn('cle_idempotence');
            }
            if (Schema::hasColumn('penalites', 'date_fin')) {
                $table->dropColumn('date_fin');
            }
            if (Schema::hasColumn('penalites', 'commentaire_application')) {
                $table->dropColumn('commentaire_application');
            }
            if (Schema::hasColumn('penalites', 'applique_par')) {
                $table->dropForeign(['applique_par']);
                $table->dropColumn('applique_par');
            }
        });
    }
};
