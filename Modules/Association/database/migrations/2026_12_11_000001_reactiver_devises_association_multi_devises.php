<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lot 1 multi-devises : plusieurs devises peuvent désormais être actives pour
 * une association, une seule restant la devise par défaut. L'ancienne logique
 * (Lot 12a) désactivait toutes les autres devises à chaque changement : on
 * réactive ici les devises globales qui avaient été masquées.
 *
 * On aligne également les modèles de caution existants sur la devise par
 * défaut de leur association : avant le multi-devises, ils étaient créés de
 * force dans cette devise, et certains pointaient vers d'anciens doublons
 * globaux (FCFA/XOF) qui ne correspondaient pas à la devise des cycles.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('association_devises') || ! Schema::hasTable('devises')) {
            return;
        }

        $devisesGlobalesActives = DB::table('devises')
            ->whereNull('association_id')
            ->where('statut', 'actif')
            ->pluck('id');

        if ($devisesGlobalesActives->isEmpty()) {
            return;
        }

        DB::table('association_devises')
            ->whereIn('devise_id', $devisesGlobalesActives)
            ->update(['est_actif' => true]);

        if (! Schema::hasTable('modeles_cautions') || ! Schema::hasColumn('modeles_cautions', 'devise_id')) {
            return;
        }

        $fallback = DB::table('devises')
            ->whereNull('association_id')
            ->where('statut', 'actif')
            ->where('code_devise', 'XOF')
            ->value('id')
            ?? DB::table('devises')
                ->whereNull('association_id')
                ->where('statut', 'actif')
                ->value('id');

        foreach (DB::table('associations')->pluck('id') as $associationId) {
            $deviseDefaut = DB::table('association_devises')
                ->where('association_id', $associationId)
                ->where('est_defaut', true)
                ->value('devise_id')
                ?? DB::table('association_devises')
                    ->where('association_id', $associationId)
                    ->where('est_actif', true)
                    ->value('devise_id')
                ?? $fallback;

            if (! $deviseDefaut) {
                continue;
            }

            DB::table('modeles_cautions')
                ->where('association_id', $associationId)
                ->where(function ($query) use ($deviseDefaut) {
                    $query->whereNull('devise_id')
                        ->orWhere('devise_id', '!=', $deviseDefaut);
                })
                ->update(['devise_id' => $deviseDefaut]);
        }
    }

    public function down(): void
    {
        // Aucun retour arrière : l'activation multiple est le comportement attendu.
    }
};
