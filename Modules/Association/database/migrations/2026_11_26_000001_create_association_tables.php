<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Table associations
        if (!Schema::hasTable('associations')) {
            Schema::create('associations', function (Blueprint $table) {
                $table->id();
                $table->string('nom');
                $table->string('adresse')->nullable();
                $table->string('moyen_paiement')->nullable();
                $table->enum('statut', ['en_attente', 'en_activite', 'suspendue'])->default('en_attente');
                $table->timestamps();
            });
        }

        // 2. Clés d'accès
        if (!Schema::hasTable('cles_acces')) {
            Schema::create('cles_acces', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->nullOnDelete();
                $table->string('cle')->unique();
                $table->enum('statut', ['non_utilise', 'utilise', 'revoque'])->default('non_utilise');
                $table->timestamps();
            });
        }

        // 3. Rôles
        if (!Schema::hasTable('roles')) {
            Schema::create('roles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('nom');
                $table->string('description')->nullable();
                $table->boolean('statut')->default(true);
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        }

        // 4. Permissions
        if (!Schema::hasTable('permissions')) {
            Schema::create('permissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('nom');
                $table->string('description')->nullable();
                $table->string('groupe')->nullable();
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        } else {
            Schema::table('permissions', function (Blueprint $table) {
                if (!Schema::hasColumn('permissions', 'association_id')) {
                    $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->cascadeOnDelete();
                }
                if (!Schema::hasColumn('permissions', 'groupe')) {
                    $table->string('groupe')->nullable()->after('description');
                }
                if (!Schema::hasColumn('permissions', 'est_defaut')) {
                    $table->boolean('est_defaut')->default(false)->after('groupe');
                }
            });
        }

        // 5. Liaison Rôles - Permissions
        if (!Schema::hasTable('roles_permissions')) {
            Schema::create('roles_permissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->timestamps();
            });
        }

        // 6. User Permissions
        if (!Schema::hasTable('user_permissions')) {
            Schema::create('user_permissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
                $table->boolean('autorise')->default(true);
                $table->timestamps();
                $table->unique(['user_id', 'permission_id']);
            });
        } else {
            Schema::table('user_permissions', function (Blueprint $table) {
                if (!Schema::hasColumn('user_permissions', 'association_id')) {
                    $table->foreignId('association_id')->nullable()->after('id')->constrained('associations')->cascadeOnDelete();
                }
            });
        }

        // 7. Statuts Membres
        if (!Schema::hasTable('statuts_membres')) {
            Schema::create('statuts_membres', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_statut');
                $table->string('description_statut');
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        }

        // 8. Statuts Users
        if (!Schema::hasTable('statuts_users')) {
            Schema::create('statuts_users', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_statut');
                $table->string('description_statut');
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        }

        // 9. Périodicités
        if (!Schema::hasTable('periodicites')) {
            Schema::create('periodicites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_periodicite');
                $table->string('description');
                $table->integer('duree_jours')->nullable();
                $table->integer('duree_mois')->nullable();
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        }

        // 10. Devises
        if (!Schema::hasTable('devises')) {
            Schema::create('devises', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->string('code_devise');
                $table->string('nom_devise');
                $table->boolean('est_defaut')->default(false);
                $table->timestamps();
            });
        }

        // 11. Règles Pénalités
        if (!Schema::hasTable('regles_penalites')) {
            Schema::create('regles_penalites', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->string('nom');
                $table->text('description')->nullable();
                $table->string('action_a_effectuer');
                $table->text('condition_application');
                $table->decimal('valeur', 10, 2)->nullable();
                $table->boolean('actif')->default(true);
                $table->timestamps();
            });
        }

        // 12. Chartes
        if (!Schema::hasTable('chartes')) {
            Schema::create('chartes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->text('contenu')->nullable();
                $table->string('doc_charte')->nullable();
                $table->string('doc_organigramme')->nullable();
                $table->text('contenu_organigramme')->nullable();
                $table->timestamps();
            });
        }

        // 13. Cautions
        if (!Schema::hasTable('cautions')) {
            Schema::create('cautions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->foreignId('cycle_id')->constrained('cycles')->cascadeOnDelete();
                $table->decimal('montant_initial', 15, 2);
                $table->decimal('montant_restant', 15, 2);
                $table->date('date_depot');
                $table->enum('statut', ['active', 'partiellement_utilisee', 'utilisee', 'restituee'])->default('active');
                $table->timestamps();
            });
        }

        // 14. Member Accounts
        if (!Schema::hasTable('member_accounts')) {
            Schema::create('member_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->string('login')->unique();
                $table->string('password');
                $table->boolean('actif')->default(true);
                $table->boolean('force_password_change')->default(false);
                $table->rememberToken();
                $table->timestamps();
            });
        }

        // 15. Notifications
        if (!Schema::hasTable('notifications_app')) {
            Schema::create('notifications_app', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedBigInteger('member_id')->nullable();
                $table->string('type');
                $table->string('titre');
                $table->text('message');
                $table->enum('statut', ['non_lu', 'lu'])->default('non_lu');
                $table->timestamps();
            });
        }

        // 16. Audit Logs
        if (!Schema::hasTable('audit_logs')) {
            Schema::create('audit_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('association_id')->nullable()->constrained('associations')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('action');
                $table->string('model_type')->nullable();
                $table->unsignedBigInteger('model_id')->nullable();
                $table->json('anciennes_valeurs')->nullable();
                $table->json('nouvelles_valeurs')->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('notifications_app');
        Schema::dropIfExists('member_accounts');
        Schema::dropIfExists('cautions');
        Schema::dropIfExists('chartes');
        Schema::dropIfExists('regles_penalites');
        Schema::dropIfExists('devises');
        Schema::dropIfExists('periodicites');
        Schema::dropIfExists('statuts_users');
        Schema::dropIfExists('statuts_membres');
        Schema::dropIfExists('roles_permissions');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('cles_acces');
        Schema::dropIfExists('associations');
    }
};
