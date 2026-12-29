<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'gerer_comptes_plateforme')
            ->update([
                'description' => 'Consulter les utilisateurs des associations',
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'gerer_comptes_plateforme')
            ->update([
                'description' => 'Gérer les comptes administrateurs plateforme',
                'updated_at' => now(),
            ]);
    }
};
