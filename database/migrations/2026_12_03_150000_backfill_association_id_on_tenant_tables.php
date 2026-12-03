<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Rattraper association_id sur tours depuis cycles
        DB::statement("
            UPDATE tours t
            INNER JOIN cycles c ON t.cycle_id = c.id
            SET t.association_id = c.association_id
            WHERE t.association_id IS NULL AND c.association_id IS NOT NULL
        ");

        // Rattraper association_id sur cotisations depuis tours
        DB::statement("
            UPDATE cotisations co
            INNER JOIN tours t ON co.tour_id = t.id
            SET co.association_id = t.association_id
            WHERE co.association_id IS NULL AND t.association_id IS NOT NULL
        ");

        // Rattraper association_id sur penalites depuis cycles
        DB::statement("
            UPDATE penalites p
            INNER JOIN cycles c ON p.cycle_id = c.id
            SET p.association_id = c.association_id
            WHERE p.association_id IS NULL AND c.association_id IS NOT NULL
        ");

        // Rattraper association_id sur paiements depuis cotisations
        DB::statement("
            UPDATE paiements pa
            INNER JOIN cotisations co ON pa.cotisation_id = co.id
            SET pa.association_id = co.association_id
            WHERE pa.association_id IS NULL AND co.association_id IS NOT NULL
        ");
    }

    public function down(): void
    {
        // Non destructif
    }
};
