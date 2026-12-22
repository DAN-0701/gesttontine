<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('associations') && ! Schema::hasColumn('associations', 'logo')) {
            Schema::table('associations', function (Blueprint $table) {
                $table->string('logo')->nullable()->after('email');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('associations') && Schema::hasColumn('associations', 'logo')) {
            Schema::table('associations', function (Blueprint $table) {
                $table->dropColumn('logo');
            });
        }
    }
};
