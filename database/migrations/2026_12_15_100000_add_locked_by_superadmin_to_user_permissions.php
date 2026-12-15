<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Trace des droits fixés par le superadministrateur : l'administrateur de l'association ne peut plus les modifier. */
    public function up(): void
    {
        if (! Schema::hasTable('user_permissions') || Schema::hasColumn('user_permissions', 'locked_by_superadmin')) {
            return;
        }

        Schema::table('user_permissions', function (Blueprint $table): void {
            $table->boolean('locked_by_superadmin')->default(false)->after('autorise');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_permissions') || ! Schema::hasColumn('user_permissions', 'locked_by_superadmin')) {
            return;
        }

        Schema::table('user_permissions', function (Blueprint $table): void {
            $table->dropColumn('locked_by_superadmin');
        });
    }
};
