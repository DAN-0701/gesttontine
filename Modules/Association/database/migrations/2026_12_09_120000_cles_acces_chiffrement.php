<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les clés d'accès ne sont plus stockées en clair :
     * - `cle_hash` (SHA-256) sert à retrouver la clé lors de la saisie ;
     * - `cle_chiffree` (chiffrement réversible) permet de réafficher la clé
     *   au super administrateur à tout moment.
     */
    public function up(): void
    {
        Schema::table('cles_acces', function (Blueprint $table) {
            if (!Schema::hasColumn('cles_acces', 'cle_chiffree')) {
                $table->text('cle_chiffree')->nullable()->after('cle');
            }
            if (!Schema::hasColumn('cles_acces', 'cle_hash')) {
                $table->string('cle_hash', 64)->nullable()->unique()->after('cle_chiffree');
            }
        });

        // Reprise des clés existantes : on calcule le hash et on chiffre la
        // valeur avant de vider la colonne en clair.
        $anciennesCles = DB::table('cles_acces')
            ->whereNotNull('cle')
            ->where('cle', '!=', '')
            ->get(['id', 'cle']);

        foreach ($anciennesCles as $ancienne) {
            try {
                DB::table('cles_acces')->where('id', $ancienne->id)->update([
                    'cle_hash' => hash('sha256', trim($ancienne->cle)),
                    'cle_chiffree' => Crypt::encryptString($ancienne->cle),
                ]);
            } catch (\Throwable $e) {
                // On n'interrompt pas la migration pour une clé illisible.
            }
        }

        Schema::table('cles_acces', function (Blueprint $table) {
            $table->string('cle')->nullable()->change();
        });

        // Plus aucune clé en clair en base.
        DB::table('cles_acces')->update(['cle' => null]);
    }

    public function down(): void
    {
        Schema::table('cles_acces', function (Blueprint $table) {
            $table->string('cle')->nullable(false)->change();
        });

        foreach (DB::table('cles_acces')->whereNotNull('cle_chiffree')->get(['id', 'cle_chiffree']) as $ligne) {
            try {
                DB::table('cles_acces')->where('id', $ligne->id)->update([
                    'cle' => Crypt::decryptString($ligne->cle_chiffree),
                ]);
            } catch (\Throwable $e) {
                // Ignorer une valeur non déchiffrable.
            }
        }

        Schema::table('cles_acces', function (Blueprint $table) {
            $table->dropUnique(['cle_hash']);
            $table->dropColumn(['cle_chiffree', 'cle_hash']);
        });
    }
};
