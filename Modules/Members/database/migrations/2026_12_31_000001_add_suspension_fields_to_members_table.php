<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('members')) {
            return;
        }

        Schema::table('members', function (Blueprint $table) {
            if (! Schema::hasColumn('members', 'motif_suspension')) {
                $table->text('motif_suspension')->nullable()->after('statut_id');
            }
            if (! Schema::hasColumn('members', 'desactivation_fin')) {
                $table->timestamp('desactivation_fin')->nullable()->after('motif_suspension');
            }
            if (! Schema::hasColumn('members', 'statut_modifie_par')) {
                $table->unsignedBigInteger('statut_modifie_par')->nullable()->after('desactivation_fin');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('members')) {
            return;
        }

        Schema::table('members', function (Blueprint $table) {
            foreach (['motif_suspension', 'desactivation_fin', 'statut_modifie_par'] as $column) {
                if (Schema::hasColumn('members', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
