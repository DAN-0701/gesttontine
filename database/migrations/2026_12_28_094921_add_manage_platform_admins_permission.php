<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var array<string, string> */
    private const PERMISSIONS = [
        'creer_administrateur_plateforme' => 'Créer des administrateurs plateforme',
        'modifier_administrateur_plateforme' => 'Modifier les administrateurs plateforme',
        'activer_desactiver_administrateur_plateforme' => 'Activer ou désactiver les administrateurs plateforme',
        'gerer_permissions_administrateur_plateforme' => 'Accorder ou retirer des permissions aux administrateurs plateforme',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $now = now();
        $columns = Schema::getColumnListing('permissions');

        foreach (self::PERMISSIONS as $nom => $description) {
            $exists = DB::table('permissions')
                ->whereNull('association_id')
                ->where('nom', $nom)
                ->exists();

            if ($exists) {
                continue;
            }

            $row = [
                'association_id' => null,
                'nom' => $nom,
                'description' => $description,
            ];

            if (in_array('groupe', $columns, true)) {
                $row['groupe'] = 'plateforme';
            }
            if (in_array('est_defaut', $columns, true)) {
                $row['est_defaut'] = false;
            }
            if (in_array('created_at', $columns, true)) {
                $row['created_at'] = $now;
            }
            if (in_array('updated_at', $columns, true)) {
                $row['updated_at'] = $now;
            }

            DB::table('permissions')->insert($row);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        DB::table('permissions')
            ->whereNull('association_id')
            ->whereIn('nom', array_keys(self::PERMISSIONS))
            ->delete();
    }
};
