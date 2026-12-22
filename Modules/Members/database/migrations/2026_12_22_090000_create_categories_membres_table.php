<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('categories_membres')) {
            Schema::create('categories_membres', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_categorie');
                $table->string('nom');
                $table->string('description')->nullable();
                $table->boolean('est_defaut')->default(false);
                $table->boolean('actif')->default(true);
                $table->timestamps();
            });

            DB::table('categories_membres')->insert([
                [
                    'association_id' => null,
                    'code_categorie' => 'standard',
                    'nom' => 'Standard',
                    'description' => 'Membre standard',
                    'est_defaut' => true,
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
                [
                    'association_id' => null,
                    'code_categorie' => 'vip',
                    'nom' => 'VIP',
                    'description' => 'Membre VIP',
                    'est_defaut' => true,
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            ]);
        }

        if (Schema::hasTable('members') && ! Schema::hasColumn('members', 'categorie_membre_id')) {
            Schema::table('members', function (Blueprint $table) {
                $table->foreignId('categorie_membre_id')
                    ->nullable()
                    ->after('statut_id')
                    ->constrained('categories_membres')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('members') && Schema::hasColumn('members', 'categorie_membre_id')) {
            Schema::table('members', function (Blueprint $table) {
                $table->dropConstrainedForeignId('categorie_membre_id');
            });
        }

        Schema::dropIfExists('categories_membres');
    }
};
