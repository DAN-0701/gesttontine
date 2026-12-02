<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            // Drop old unique constraint on 'nom' alone if it exists
            $table->dropUnique('permissions_nom_unique');

            // Add composite unique constraint (association_id, nom)
            $table->unique(['association_id', 'nom'], 'permissions_association_nom_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table) {
            $table->dropUnique('permissions_association_nom_unique');
            $table->unique('nom', 'permissions_nom_unique');
        });
    }
};
