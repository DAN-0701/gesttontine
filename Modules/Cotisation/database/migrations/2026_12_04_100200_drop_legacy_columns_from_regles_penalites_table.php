<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Supprime les anciennes colonnes de texte libre devenues redondantes.
     */
    public function up(): void
    {
        if (!Schema::hasTable('regles_penalites')) {
            return;
        }

        Schema::table('regles_penalites', function (Blueprint $table) {
            if (Schema::hasColumn('regles_penalites', 'action_a_effectuer')) {
                $table->dropColumn('action_a_effectuer');
            }
            if (Schema::hasColumn('regles_penalites', 'condition_application')) {
                $table->dropColumn('condition_application');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('regles_penalites')) {
            return;
        }

        Schema::table('regles_penalites', function (Blueprint $table) {
            if (!Schema::hasColumn('regles_penalites', 'action_a_effectuer')) {
                $table->string('action_a_effectuer')->nullable();
            }
            if (!Schema::hasColumn('regles_penalites', 'condition_application')) {
                $table->text('condition_application')->nullable();
            }
        });
    }
};
