<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('moyens_paiement')) {
            return;
        }

        $ids = DB::table('moyens_paiement')
            ->whereNull('association_id')
            ->where('code_paiement', 'MAIN_EN_MAIN')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('souscriptions_abonnement') && Schema::hasColumn('souscriptions_abonnement', 'moyen_paiement_id')) {
            DB::table('souscriptions_abonnement')
                ->whereIn('moyen_paiement_id', $ids)
                ->update(['moyen_paiement_id' => null]);
        }

        if (Schema::hasTable('association_moyens_paiement')) {
            DB::table('association_moyens_paiement')
                ->whereIn('moyen_paiement_id', $ids)
                ->delete();
        }

        DB::table('moyens_paiement')
            ->whereIn('id', $ids)
            ->delete();
    }

    public function down(): void
    {
        // Suppression définitive du moyen de paiement "main en main" du catalogue de base.
    }
};
