<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Ajouter association_id et role_id à users
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
            if (!Schema::hasColumn('users', 'role_id')) {
                $table->foreignId('role_id')->nullable()->after('association_id')->constrained('roles')->nullOnDelete();
            }
            if (!Schema::hasColumn('users', 'statut_id')) {
                $table->foreignId('statut_id')->nullable()->after('role_id')->constrained('statuts_users')->nullOnDelete();
            }
            if (!Schema::hasColumn('users', 'force_password_change')) {
                $table->boolean('force_password_change')->default(false)->after('password');
            }
            if (!Schema::hasColumn('users', 'remember_token')) {
                $table->rememberToken();
            }
        });

        // Ajouter association_id à members
        Schema::table('members', function (Blueprint $table) {
            if (!Schema::hasColumn('members', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
            if (!Schema::hasColumn('members', 'statut_id')) {
                $table->foreignId('statut_id')->nullable()->after('statut')->constrained('statuts_membres')->nullOnDelete();
            }
            if (!Schema::hasColumn('members', 'type_piece_identite')) {
                $table->string('type_piece_identite')->nullable()->after('adresse');
            }
            if (!Schema::hasColumn('members', 'numero_piece_identite')) {
                $table->string('numero_piece_identite')->nullable()->after('type_piece_identite');
            }
            if (!Schema::hasColumn('members', 'user_id')) {
                $table->foreignId('user_id')->nullable()->after('numero_piece_identite')->constrained('users')->nullOnDelete();
            }
        });

        // Ajouter association_id à cycles
        Schema::table('cycles', function (Blueprint $table) {
            if (!Schema::hasColumn('cycles', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
            if (!Schema::hasColumn('cycles', 'periodicite_id')) {
                $table->foreignId('periodicite_id')->nullable()->after('periodicite')->constrained('periodicites')->nullOnDelete();
            }
            if (!Schema::hasColumn('cycles', 'devise_id')) {
                $table->foreignId('devise_id')->nullable()->after('periodicite_id')->constrained('devises')->nullOnDelete();
            }
            if (!Schema::hasColumn('cycles', 'cycle_parent_id')) {
                $table->foreignId('cycle_parent_id')->nullable()->after('devise_id')->constrained('cycles')->nullOnDelete();
            }
        });

        // Ajouter association_id à cotisations
        Schema::table('cotisations', function (Blueprint $table) {
            if (!Schema::hasColumn('cotisations', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
        });

        // Ajouter association_id et type_paiement à paiements
        Schema::table('paiements', function (Blueprint $table) {
            if (!Schema::hasColumn('paiements', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
            if (!Schema::hasColumn('paiements', 'type_paiement')) {
                $table->enum('type_paiement', ['normal', 'anticipe_partiel', 'anticipe_total'])->default('normal')->after('association_id');
            }
        });

        // Ajouter association_id à penalites
        Schema::table('penalites', function (Blueprint $table) {
            if (!Schema::hasColumn('penalites', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
            if (!Schema::hasColumn('penalites', 'regle_penalite_id')) {
                $table->foreignId('regle_penalite_id')->nullable()->after('association_id')->constrained('regles_penalites')->nullOnDelete();
            }
        });

        // Ajouter association_id à tours
        Schema::table('tours', function (Blueprint $table) {
            if (!Schema::hasColumn('tours', 'association_id')) {
                $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        $tables = [
            'users' => ['association_id', 'role_id', 'statut_id'],
            'members' => ['association_id', 'statut_id', 'type_piece_identite', 'numero_piece_identite', 'user_id'],
            'cycles' => ['association_id', 'periodicite_id', 'devise_id', 'cycle_parent_id'],
            'cotisations' => ['association_id'],
            'paiements' => ['association_id', 'type_paiement'],
            'penalites' => ['association_id', 'regle_penalite_id'],
            'tours' => ['association_id'],
        ];

        foreach ($tables as $table => $columns) {
            Schema::table($table, function (Blueprint $t) use ($columns) {
                $t->dropColumn($columns);
            });
        }
    }
};
