<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('members', 'pays_residence')) {
            Schema::table('members', function (Blueprint $table) {
                $table->string('pays_residence', 2)->nullable()->after('adresse');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('members', 'pays_residence')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropColumn('pays_residence');
            });
        }
    }
};
