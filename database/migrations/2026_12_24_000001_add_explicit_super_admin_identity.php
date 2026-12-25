<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Le Super Administrateur est désormais identifié par une colonne explicite et
 * non plus par l'absence d'association. Les comptes entreprise existants sans
 * association sont promus une seule fois, de façon explicite, par cette migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_super_admin')->default(false)->after('association_id')->index();
            });
        }

        DB::table('users')
            ->whereNull('association_id')
            ->where('is_super_admin', false)
            ->update(['is_super_admin' => true]);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_super_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropIndex(['is_super_admin']);
                $table->dropColumn('is_super_admin');
            });
        }
    }
};
