<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Les UPDATE ... JOIN ne sont pas supportés par SQLite : on utilise des boucles portables.

        // Rattraper association_id sur tours depuis cycles
        $tours = DB::table('tours as t')
            ->join('cycles as c', 'c.id', '=', 't.cycle_id')
            ->whereNull('t.association_id')
            ->whereNotNull('c.association_id')
            ->select('t.id', 'c.association_id')
            ->get();

        foreach ($tours as $tour) {
            DB::table('tours')
                ->where('id', $tour->id)
                ->whereNull('association_id')
                ->update(['association_id' => $tour->association_id]);
        }

        // Rattraper association_id sur cotisations depuis tours
        $cotisations = DB::table('cotisations as co')
            ->join('tours as t', 'co.tour_id', '=', 't.id')
            ->whereNull('co.association_id')
            ->whereNotNull('t.association_id')
            ->select('co.id', 't.association_id')
            ->get();

        foreach ($cotisations as $cotisation) {
            DB::table('cotisations')
                ->where('id', $cotisation->id)
                ->whereNull('association_id')
                ->update(['association_id' => $cotisation->association_id]);
        }

        // Rattraper association_id sur penalites depuis cycles
        $penalites = DB::table('penalites as p')
            ->join('cycles as c', 'p.cycle_id', '=', 'c.id')
            ->whereNull('p.association_id')
            ->whereNotNull('c.association_id')
            ->select('p.id', 'c.association_id')
            ->get();

        foreach ($penalites as $penalite) {
            DB::table('penalites')
                ->where('id', $penalite->id)
                ->whereNull('association_id')
                ->update(['association_id' => $penalite->association_id]);
        }

        // Rattraper association_id sur paiements depuis cotisations
        $paiements = DB::table('paiements as pa')
            ->join('cotisations as co', 'pa.cotisation_id', '=', 'co.id')
            ->whereNull('pa.association_id')
            ->whereNotNull('co.association_id')
            ->select('pa.id', 'co.association_id')
            ->get();

        foreach ($paiements as $paiement) {
            DB::table('paiements')
                ->where('id', $paiement->id)
                ->whereNull('association_id')
                ->update(['association_id' => $paiement->association_id]);
        }
    }

    public function down(): void
    {
        // Non destructif
    }
};
