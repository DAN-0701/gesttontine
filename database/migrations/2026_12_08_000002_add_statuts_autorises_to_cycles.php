<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cycles') && ! Schema::hasColumn('cycles', 'statuts_autorises')) {
            Schema::table('cycles', function (Blueprint $table) {
                $table->json('statuts_autorises')->nullable()->after('montant_caution');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cycles') && Schema::hasColumn('cycles', 'statuts_autorises')) {
            Schema::table('cycles', function (Blueprint $table) {
                $table->dropColumn('statuts_autorises');
            });
        }
    }
};
