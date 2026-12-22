<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasTable('types_pieces_identite')) {
            Schema::create('types_pieces_identite', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_piece', 50);
                $table->string('nom_piece', 100);
                $table->text('description')->nullable();
                $table->boolean('statut')->default(true);
                $table->timestamps();

                $table->unique(['association_id', 'code_piece']);
            });

            // Insérer les types de pièces de base prédéfinis par le Super Administrateur (association_id = NULL)
            DB::table('types_pieces_identite')->insert([
                [
                    'association_id' => null,
                    'code_piece'     => 'CNI',
                    'nom_piece'      => 'Carte Nationale d\'Identité (CNI)',
                    'description'    => 'Pièce d\'identité officielle nationale',
                    'statut'         => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_piece'     => 'PASSEPORT',
                    'nom_piece'      => 'Passeport biométrique / ordinaire',
                    'description'    => 'Document de voyage et d\'identification international',
                    'statut'         => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_piece'     => 'PERMIS',
                    'nom_piece'      => 'Permis de conduire',
                    'description'    => 'Permis de conduire officiel',
                    'statut'         => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_piece'     => 'ATTESTATION',
                    'nom_piece'      => 'Attestation d\'identité',
                    'description'    => 'Attestation d\'identité provisoire ou consulaire',
                    'statut'         => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
                [
                    'association_id' => null,
                    'code_piece'     => 'AUTRE',
                    'nom_piece'      => 'Autre document officiel',
                    'description'    => 'Autre pièce justificative acceptée',
                    'statut'         => true,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ],
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('types_pieces_identite');
    }
};
