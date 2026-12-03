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

        // Rattraper les association_id manquants sur les membres déjà rattachés à un cycle
        DB::statement("
            UPDATE members m
            JOIN cycle_member cm ON cm.member_id = m.id
            JOIN cycles c ON c.id = cm.cycle_id
            SET m.association_id = c.association_id
            WHERE m.association_id IS NULL AND c.association_id IS NOT NULL
        ");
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
