<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Ajouter fournisseur sur moyens_paiement
        Schema::table('moyens_paiement', function (Blueprint $table) {
            if (!Schema::hasColumn('moyens_paiement', 'fournisseur')) {
                $table->enum('fournisseur', ['cinetpay', 'manuel'])->default('manuel')->after('type_paiement');
            }
        });

        DB::table('moyens_paiement')
            ->where('type_paiement', 'en_ligne')
            ->update(['fournisseur' => 'cinetpay']);

        DB::table('moyens_paiement')
            ->where('type_paiement', 'manuel')
            ->update(['fournisseur' => 'manuel']);

        // 2. Ajouter symbole, supporte_cinetpay, statut sur devises
        Schema::table('devises', function (Blueprint $table) {
            if (!Schema::hasColumn('devises', 'symbole')) {
                $table->string('symbole', 20)->nullable()->after('nom_devise');
            }
            if (!Schema::hasColumn('devises', 'supporte_cinetpay')) {
                $table->boolean('supporte_cinetpay')->default(true)->after('symbole');
            }
            if (!Schema::hasColumn('devises', 'statut')) {
                $table->enum('statut', ['actif', 'inactif'])->default('actif')->after('supporte_cinetpay');
            }
        });

        // Seed des devises globales de la plateforme (association_id = null)
        $now = now();
        $devisesPlateforme = [
            ['code_devise' => 'XOF', 'nom_devise' => 'FCFA UEMOA', 'symbole' => 'FCFA', 'supporte_cinetpay' => true],
            ['code_devise' => 'XAF', 'nom_devise' => 'FCFA CEMAC', 'symbole' => 'FCFA', 'supporte_cinetpay' => true],
            ['code_devise' => 'USD', 'nom_devise' => 'Dollar Américain', 'symbole' => '$', 'supporte_cinetpay' => true],
            ['code_devise' => 'EUR', 'nom_devise' => 'Euro', 'symbole' => '€', 'supporte_cinetpay' => true],
            ['code_devise' => 'GNF', 'nom_devise' => 'Franc Guinéen', 'symbole' => 'FG', 'supporte_cinetpay' => true],
            ['code_devise' => 'CDF', 'nom_devise' => 'Franc Congolais', 'symbole' => 'FC', 'supporte_cinetpay' => true],
        ];

        foreach ($devisesPlateforme as $d) {
            $exists = DB::table('devises')
                ->whereNull('association_id')
                ->where('code_devise', $d['code_devise'])
                ->exists();

            if (!$exists) {
                DB::table('devises')->insert([
                    'association_id'    => null,
                    'code_devise'       => $d['code_devise'],
                    'nom_devise'        => $d['nom_devise'],
                    'symbole'           => $d['symbole'],
                    'supporte_cinetpay' => $d['supporte_cinetpay'],
                    'statut'            => 'actif',
                    'est_defaut'        => $d['code_devise'] === 'XOF',
                    'created_at'        => $now,
                    'updated_at'        => $now,
                ]);
            }
        }

        // 3. Table pivot association_devises pour activation / devise par défaut par association
        if (!Schema::hasTable('association_devises')) {
            Schema::create('association_devises', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('devise_id')->constrained('devises')->cascadeOnDelete();
                $table->boolean('est_actif')->default(true);
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();

                $table->unique(['association_id', 'devise_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('association_devises');
    }
};
