<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lot 12b : bibliothèque de cautions réutilisables par association.
     * Chaque modèle est rattaché à une devise ; le montant est ensuite copié
     * et figé dans le cycle au moment de sa création.
     */
    public function up(): void
    {
        if (! Schema::hasTable('modeles_cautions')) {
            Schema::create('modeles_cautions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('devise_id')->nullable()->constrained('devises')->nullOnDelete();
                $table->string('nom');
                $table->decimal('montant', 15, 2)->default(0);
                $table->text('description')->nullable();
                $table->boolean('est_actif')->default(true);
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('modeles_cautions');
    }
};
