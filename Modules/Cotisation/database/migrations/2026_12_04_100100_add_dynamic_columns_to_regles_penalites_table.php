<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ajoute les références dynamiques aux règles de pénalités et convertit les anciennes valeurs.
     */
    public function up(): void
    {
        if (!Schema::hasTable('regles_penalites')) {
            return;
        }

        Schema::table('regles_penalites', function (Blueprint $table) {
            if (!Schema::hasColumn('regles_penalites', 'action_parametre_id')) {
                $table->foreignId('action_parametre_id')->nullable()->after('description')
                    ->constrained('parametres_penalites')->nullOnDelete();
            }
            if (!Schema::hasColumn('regles_penalites', 'condition_parametre_id')) {
                $table->foreignId('condition_parametre_id')->nullable()->after('action_parametre_id')
                    ->constrained('parametres_penalites')->nullOnDelete();
            }
            if (!Schema::hasColumn('regles_penalites', 'mode_parametre_id')) {
                $table->foreignId('mode_parametre_id')->nullable()->after('condition_parametre_id')
                    ->constrained('parametres_penalites')->nullOnDelete();
            }
            if (!Schema::hasColumn('regles_penalites', 'seuil')) {
                $table->integer('seuil')->nullable()->after('mode_parametre_id');
            }
        });

        if (!Schema::hasColumn('regles_penalites', 'action_a_effectuer')
            && !Schema::hasColumn('regles_penalites', 'condition_application')) {
            return;
        }

        $parametreId = function (string $categorie, string $code, ?int $associationId): ?int {
            $query = DB::table('parametres_penalites')
                ->where('categorie', $categorie)
                ->where('code', $code);

            if ($associationId !== null) {
                $specificId = (clone $query)->where('association_id', $associationId)->value('id');
                if ($specificId !== null) {
                    return (int) $specificId;
                }
            }

            $globalId = (clone $query)->whereNull('association_id')->value('id');

            return $globalId !== null ? (int) $globalId : null;
        };

        $regles = DB::table('regles_penalites')->get();

        foreach ($regles as $regle) {
            $associationId = $regle->association_id !== null ? (int) $regle->association_id : null;

            $actionLegacy = strtolower(trim((string) ($regle->action_a_effectuer ?? '')));
            $conditionLegacy = strtolower(trim((string) ($regle->condition_application ?? '')));

            $actionCode = match (true) {
                str_contains($actionLegacy, 'pourcentage') => 'AMENDE_POURCENTAGE',
                str_contains($actionLegacy, 'avertissement') => 'AVERTISSEMENT',
                str_contains($actionLegacy, 'suspension_vote') => 'SUSPENSION_VOTE',
                str_contains($actionLegacy, 'suspension_participation') => 'SUSPENSION_PARTICIPATION',
                str_contains($actionLegacy, 'exclusion') => 'EXCLUSION_TEMPORAIRE',
                str_contains($actionLegacy, 'blocage') => 'BLOCAGE_COTISATION',
                default => 'AMENDE',
            };

            $conditionCode = match (true) {
                str_contains($conditionLegacy, 'reunion') => 'ABSENCE_REUNION',
                str_contains($conditionLegacy, 'assemblee') => 'ABSENCE_ASSEMBLEE',
                str_contains($conditionLegacy, 'absence_tour'), str_contains($conditionLegacy, 'absence au tour') => 'ABSENCE_TOUR',
                str_contains($conditionLegacy, 'versement') => 'RETARD_VERSEMENT',
                str_contains($conditionLegacy, 'reglement') => 'NON_RESPECT_REGLEMENT',
                default => 'RETARD_COTISATION',
            };

            DB::table('regles_penalites')->where('id', $regle->id)->update([
                'action_parametre_id' => $parametreId('action', $actionCode, $associationId),
                'condition_parametre_id' => $parametreId('condition', $conditionCode, $associationId),
                'mode_parametre_id' => $parametreId('mode', 'AUTOMATIQUE', $associationId),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('regles_penalites')) {
            return;
        }

        Schema::table('regles_penalites', function (Blueprint $table) {
            foreach (['action_parametre_id', 'condition_parametre_id', 'mode_parametre_id', 'seuil'] as $column) {
                if (Schema::hasColumn('regles_penalites', $column)) {
                    if (str_ends_with($column, '_id')) {
                        $table->dropForeign([$column]);
                    }
                    $table->dropColumn($column);
                }
            }
        });
    }
};
