<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $exists = DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'voir_administrateurs_plateforme')
            ->exists();

        if ($exists) {
            return;
        }

        $columns = Schema::getColumnListing('permissions');
        $row = [
            'association_id' => null,
            'nom' => 'voir_administrateurs_plateforme',
            'description' => 'Consulter et rechercher les administrateurs plateforme',
        ];

        if (in_array('groupe', $columns, true)) {
            $row['groupe'] = 'plateforme';
        }
        if (in_array('est_defaut', $columns, true)) {
            $row['est_defaut'] = false;
        }
        if (in_array('created_at', $columns, true)) {
            $row['created_at'] = now();
        }
        if (in_array('updated_at', $columns, true)) {
            $row['updated_at'] = now();
        }

        DB::table('permissions')->insert($row);
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereNull('association_id')
            ->where('nom', 'voir_administrateurs_plateforme')
            ->delete();
    }
};
