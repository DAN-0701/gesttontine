<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('associations') && ! Schema::hasColumn('associations', 'utilisation_automatique_caution')) {
            Schema::table('associations', function (Blueprint $table) {
                $table->boolean('utilisation_automatique_caution')->default(false)->after('statut');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('associations') && Schema::hasColumn('associations', 'utilisation_automatique_caution')) {
            Schema::table('associations', function (Blueprint $table) {
                $table->dropColumn('utilisation_automatique_caution');
            });
        }
    }
};
