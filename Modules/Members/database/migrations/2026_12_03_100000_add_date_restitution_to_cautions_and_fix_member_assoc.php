<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cautions') && !Schema::hasColumn('cautions', 'date_restitution')) {
            Schema::table('cautions', function (Blueprint $table) {
                $table->timestamp('date_restitution')->nullable()->after('date_depot');
            });
        }

        // Rattraper les association_id manquants sur les membres déjà rattachés à un cycle.
        // Boucle portable MySQL / SQLite (les UPDATE ... JOIN ne sont pas supportés par SQLite).
        $rattachements = DB::table('cycle_member as cm')
            ->join('cycles as c', 'c.id', '=', 'cm.cycle_id')
            ->whereNotNull('c.association_id')
            ->select('cm.member_id', 'c.association_id')
            ->get();

        foreach ($rattachements as $rattachement) {
            DB::table('members')
                ->where('id', $rattachement->member_id)
                ->whereNull('association_id')
                ->update(['association_id' => $rattachement->association_id]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cautions') && Schema::hasColumn('cautions', 'date_restitution')) {
            Schema::table('cautions', function (Blueprint $table) {
                $table->dropColumn('date_restitution');
            });
        }
    }
};
