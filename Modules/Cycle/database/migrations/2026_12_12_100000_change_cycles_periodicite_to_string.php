<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La colonne « periodicite » était limitée à quatre valeurs (enum).
     * Les associations peuvent désormais définir leurs propres périodicités
     * (ex. bimensuelle, journalière…) : on stocke donc le code libre choisi.
     * La périodicité exacte reste aussi référencée via « periodicite_id ».
     */
    public function up(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->string('periodicite', 50)->default('mensuelle')->change();
        });
    }

    public function down(): void
    {
        Schema::table('cycles', function (Blueprint $table) {
            $table->enum('periodicite', ['mensuelle', 'trimestrielle', 'semestrielle', 'annuelle'])
                ->default('mensuelle')
                ->change();
        });
    }
};
