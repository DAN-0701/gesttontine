<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lot 12a : la devise de l'association est copiée dans le cycle à sa
     * création puis figée. On conserve l'identifiant mais aussi le code et le
     * symbole afin que l'historique reste lisible même si le référentiel change.
     */
    public function up(): void
    {
        if (Schema::hasTable('cycles')) {
            Schema::table('cycles', function (Blueprint $table) {
                if (! Schema::hasColumn('cycles', 'devise_code')) {
                    $table->string('devise_code', 10)->nullable()->after('devise_id');
                }
                if (! Schema::hasColumn('cycles', 'devise_symbole')) {
                    $table->string('devise_symbole', 20)->nullable()->after('devise_code');
                }
            });

            $this->backfillCycles();
        }
    }

    private function backfillCycles(): void
    {
        if (! Schema::hasTable('devises')) {
            return;
        }

        $devises = DB::table('devises')->get()->keyBy('id');

        $defaultGlobal = DB::table('devises')
            ->whereNull('association_id')
            ->where('statut', 'actif')
            ->where('code_devise', 'XOF')
            ->first()
            ?? DB::table('devises')
                ->whereNull('association_id')
                ->where('statut', 'actif')
                ->orderBy('id')
                ->first();

        $cycles = DB::table('cycles')->get();

        foreach ($cycles as $cycle) {
            $deviseId = $cycle->devise_id;

            if (! $deviseId && $cycle->association_id && Schema::hasTable('association_devises')) {
                $deviseId = DB::table('association_devises')
                    ->where('association_id', $cycle->association_id)
                    ->where('est_defaut', true)
                    ->where('est_actif', true)
                    ->value('devise_id');
            }

            $devise = $deviseId ? ($devises->get($deviseId) ?? null) : null;
            if (! $devise) {
                $devise = $defaultGlobal;
            }

            if (! $devise) {
                continue;
            }

            DB::table('cycles')->where('id', $cycle->id)->update([
                'devise_id'      => $cycle->devise_id ?: $devise->id,
                'devise_code'    => $cycle->devise_code ?: $devise->code_devise,
                'devise_symbole' => $cycle->devise_symbole ?: ($devise->symbole ?: $devise->code_devise),
            ]);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('cycles')) {
            Schema::table('cycles', function (Blueprint $table) {
                if (Schema::hasColumn('cycles', 'devise_symbole')) {
                    $table->dropColumn('devise_symbole');
                }
                if (Schema::hasColumn('cycles', 'devise_code')) {
                    $table->dropColumn('devise_code');
                }
            });
        }
    }
};
