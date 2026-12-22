<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $exists = DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', 'en_attente')
            ->exists();

        if (! $exists) {
            DB::table('statuts_users')->insert([
                'association_id' => null,
                'code_statut' => 'en_attente',
                'description_statut' => 'En attente de première connexion',
                'actif' => true,
                'est_defaut' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('statuts_users')
            ->whereNull('association_id')
            ->where('code_statut', 'en_attente')
            ->delete();
    }
};
