<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Informations administratives modifiables de l'association.
        Schema::table('associations', function (Blueprint $table) {
            if (! Schema::hasColumn('associations', 'numero_depot')) {
                $table->string('numero_depot', 100)->nullable()->after('adresse');
            }
            if (! Schema::hasColumn('associations', 'telephone')) {
                $table->string('telephone', 30)->nullable()->after('numero_depot');
            }
            if (! Schema::hasColumn('associations', 'email')) {
                $table->string('email')->nullable()->after('telephone');
            }
            if (! Schema::hasColumn('associations', 'informations_admin')) {
                $table->text('informations_admin')->nullable()->after('email');
            }
        });

        // Activation / désactivation des paramètres (les lignes restent conservées).
        foreach (['statuts_membres', 'statuts_users', 'periodicites'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'actif')) {
                    $table->boolean('actif')->default(true)->after('est_defaut');
                }
            });
        }

        // Suppression logique des comptes et des rôles.
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'deleted_at')) {
                $table->softDeletes();
            }
        });

        Schema::table('roles', function (Blueprint $table) {
            if (! Schema::hasColumn('roles', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down(): void
    {
        Schema::table('roles', function (Blueprint $table) {
            if (Schema::hasColumn('roles', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });

        foreach (['statuts_membres', 'statuts_users', 'periodicites'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (Schema::hasColumn($tableName, 'actif')) {
                    $table->dropColumn('actif');
                }
            });
        }

        Schema::table('associations', function (Blueprint $table) {
            foreach (['numero_depot', 'telephone', 'email', 'informations_admin'] as $column) {
                if (Schema::hasColumn('associations', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
