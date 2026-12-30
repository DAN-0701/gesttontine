<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moyens_paiement')) {
            return;
        }

        if (! Schema::hasColumn('moyens_paiement', 'plateforme_seulement')) {
            Schema::table('moyens_paiement', function (Blueprint $table) {
                $table->boolean('plateforme_seulement')->default(false)->after('est_global');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('moyens_paiement')) {
            return;
        }

        if (Schema::hasColumn('moyens_paiement', 'plateforme_seulement')) {
            Schema::table('moyens_paiement', function (Blueprint $table) {
                $table->dropColumn('plateforme_seulement');
            });
        }
    }
};
