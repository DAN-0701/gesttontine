<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Catalogue unique des paramètres de pénalités.
     * association_id NULL = paramètre global, sinon paramètre propre à une association.
     */
    public function up(): void
    {
        if (!Schema::hasTable('parametres_penalites')) {
            Schema::create('parametres_penalites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('categorie', 20);
                $table->string('code', 80);
                $table->string('nom', 150);
                $table->text('description')->nullable();
                $table->string('unite_valeur', 20)->nullable();
                $table->boolean('autorise_automatique')->default(false);
                $table->boolean('autorise_manuelle')->default(true);
                $table->boolean('actif')->default(true);
                $table->timestamps();

                $table->unique(['association_id', 'categorie', 'code'], 'parametres_penalites_scope_unique');
                $table->index(['association_id', 'categorie', 'actif'], 'parametres_penalites_scope_index');
            });
        }

        $now = now();

        $parametres = [
            // Actions
            ['categorie' => 'action', 'code' => 'AMENDE', 'nom' => 'Amende', 'description' => 'Sanction financière forfaitaire.', 'unite_valeur' => 'FCFA'],
            ['categorie' => 'action', 'code' => 'AMENDE_POURCENTAGE', 'nom' => 'Amende en pourcentage', 'description' => 'Sanction financière calculée sur le montant de la cotisation.', 'unite_valeur' => '%'],
            ['categorie' => 'action', 'code' => 'AVERTISSEMENT', 'nom' => 'Avertissement', 'description' => 'Sanction non financière sans durée.', 'unite_valeur' => null],
            ['categorie' => 'action', 'code' => 'SUSPENSION_VOTE', 'nom' => 'Suspension du droit de vote', 'description' => 'Prive temporairement le membre de son droit de vote.', 'unite_valeur' => 'jours'],
            ['categorie' => 'action', 'code' => 'SUSPENSION_PARTICIPATION', 'nom' => 'Suspension de participation', 'description' => 'Prive temporairement le membre de sa participation aux activités.', 'unite_valeur' => 'jours'],
            ['categorie' => 'action', 'code' => 'EXCLUSION_TEMPORAIRE', 'nom' => 'Exclusion temporaire', 'description' => 'Exclut temporairement le membre du groupe.', 'unite_valeur' => 'jours'],
            ['categorie' => 'action', 'code' => 'BLOCAGE_COTISATION', 'nom' => 'Blocage de cotisation', 'description' => 'Bloque temporairement la possibilité de cotiser.', 'unite_valeur' => 'jours'],

            // Conditions
            ['categorie' => 'condition', 'code' => 'RETARD_COTISATION', 'nom' => 'Retard de cotisation', 'description' => 'La cotisation est impayée après la date d\'échéance.', 'unite_valeur' => 'jours'],
            ['categorie' => 'condition', 'code' => 'ABSENCE_REUNION', 'nom' => 'Absence à une réunion', 'description' => 'Le membre est absent à une réunion.', 'unite_valeur' => 'nombre'],
            ['categorie' => 'condition', 'code' => 'ABSENCE_ASSEMBLEE', 'nom' => 'Absence à une assemblée', 'description' => 'Le membre est absent à une assemblée.', 'unite_valeur' => 'nombre'],
            ['categorie' => 'condition', 'code' => 'ABSENCE_TOUR', 'nom' => 'Absence à un tour', 'description' => 'Le membre est absent lors de son tour.', 'unite_valeur' => 'nombre'],
            ['categorie' => 'condition', 'code' => 'RETARD_VERSEMENT', 'nom' => 'Retard de versement', 'description' => 'Le versement attendu n\'a pas été effectué à temps.', 'unite_valeur' => 'jours'],
            ['categorie' => 'condition', 'code' => 'NON_RESPECT_REGLEMENT', 'nom' => 'Non-respect du règlement', 'description' => 'Le membre ne respecte pas le règlement intérieur.', 'unite_valeur' => null],

            // Modes
            ['categorie' => 'mode', 'code' => 'AUTOMATIQUE', 'nom' => 'Automatique', 'description' => 'La règle est appliquée par le moteur automatique.', 'unite_valeur' => null, 'autorise_automatique' => true, 'autorise_manuelle' => false],
            ['categorie' => 'mode', 'code' => 'MANUELLE', 'nom' => 'Manuelle', 'description' => 'La règle est appliquée uniquement par un utilisateur autorisé.', 'unite_valeur' => null, 'autorise_automatique' => false, 'autorise_manuelle' => true],
            ['categorie' => 'mode', 'code' => 'MIXTE', 'nom' => 'Mixte', 'description' => 'La règle peut être appliquée automatiquement ou manuellement.', 'unite_valeur' => null, 'autorise_automatique' => true, 'autorise_manuelle' => true],
        ];

        foreach ($parametres as $parametre) {
            DB::table('parametres_penalites')->updateOrInsert(
                [
                    'association_id' => null,
                    'categorie' => $parametre['categorie'],
                    'code' => $parametre['code'],
                ],
                [
                    'nom' => $parametre['nom'],
                    'description' => $parametre['description'],
                    'unite_valeur' => $parametre['unite_valeur'],
                    'autorise_automatique' => $parametre['autorise_automatique'] ?? false,
                    'autorise_manuelle' => $parametre['autorise_manuelle'] ?? true,
                    'actif' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('parametres_penalites');
    }
};
