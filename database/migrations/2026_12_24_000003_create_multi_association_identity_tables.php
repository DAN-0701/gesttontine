<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Identité commune et multi-associations (additif).
 *
 * - member_account_members : table de liaison autoritative entre un compte
 *   membre et ses fiches `members` (une fiche par association, jamais fusionnée).
 * - member_account_link_codes : codes de rattachement volontaires, à usage
 *   unique, héchés et limités dans le temps.
 * - login_account_merges : demandes de regroupement volontaire de deux comptes.
 * - login_email_changes : changement d'email de connexion protégé.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('member_account_members')) {
            Schema::create('member_account_members', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('member_account_id')->nullable()->constrained('member_accounts')->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
                $table->foreignId('member_id')->constrained('members')->cascadeOnDelete();
                $table->foreignId('association_id')->nullable()->constrained('associations')->cascadeOnDelete();
                $table->boolean('actif')->default(true);
                $table->timestamps();

                $table->unique(['member_account_id', 'member_id'], 'account_member_unique');
                $table->unique(['user_id', 'member_id'], 'user_member_unique');
                $table->index(['member_account_id', 'association_id'], 'account_assoc_index');
                $table->index(['user_id', 'association_id'], 'user_assoc_index');
            });
        }

        if (! Schema::hasTable('login_link_codes')) {
            Schema::create('login_link_codes', function (Blueprint $table): void {
                $table->id();
                $table->string('account_type', 20);
                $table->unsignedBigInteger('account_id');
                $table->string('code_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('used_at')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->unsignedSmallInteger('max_attempts')->default(5);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['account_type', 'account_id'], 'link_code_account_index');
            });
        }

        if (! Schema::hasTable('login_account_merges')) {
            Schema::create('login_account_merges', function (Blueprint $table): void {
                $table->id();
                $table->string('source_type', 20);
                $table->unsignedBigInteger('source_id');
                $table->string('target_type', 20);
                $table->unsignedBigInteger('target_id');
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('source_confirmed_at')->nullable();
                $table->timestamp('target_confirmed_at')->nullable();
                $table->string('statut', 20)->default('en_attente');
                $table->timestamps();

                $table->index(['source_type', 'source_id'], 'merge_source_index');
                $table->index(['target_type', 'target_id'], 'merge_target_index');
            });
        }

        if (! Schema::hasTable('login_email_changes')) {
            Schema::create('login_email_changes', function (Blueprint $table): void {
                $table->id();
                $table->string('account_type', 20);
                $table->unsignedBigInteger('account_id');
                $table->string('new_email');
                $table->string('token_hash', 64)->unique();
                $table->timestamp('expires_at');
                $table->timestamp('confirmed_at')->nullable();
                $table->timestamps();

                $table->index(['account_type', 'account_id'], 'email_change_account_index');
            });
        }

        if (! Schema::hasTable('user_association_memberships')) {
            Schema::create('user_association_memberships', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('association_id')->constrained('associations')->cascadeOnDelete();
                $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
                $table->foreignId('statut_id')->nullable()->constrained('statuts_users')->nullOnDelete();
                $table->boolean('actif')->default(true);
                $table->timestamps();

                $table->unique(['user_id', 'association_id'], 'user_assoc_membership_unique');
                $table->index(['association_id'], 'user_assoc_membership_assoc_index');
            });
        }

        foreach (['users', 'member_accounts'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'merged_into_id')) {
                    $table->unsignedBigInteger('merged_into_id')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'deactivated_at')) {
                    $table->timestamp('deactivated_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('members')) {
            Schema::table('members', function (Blueprint $table): void {
                if (! Schema::hasColumn('members', 'en_attente_rattachement')) {
                    $table->boolean('en_attente_rattachement')->default(false)->after('statut');
                }
            });

            // Une même personne peut avoir une fiche par association : le téléphone
            // doit être unique par association, plus globalement.
            $this->relaxGlobalPhoneUniqueness();
        }

        if (Schema::hasTable('users') && Schema::hasColumn('users', 'association_id')) {
            $users = DB::table('users')->whereNotNull('association_id')->get();
            foreach ($users as $user) {
                DB::table('user_association_memberships')->insertOrIgnore([
                    'user_id' => $user->id,
                    'association_id' => $user->association_id,
                    'role_id' => $user->role_id ?? null,
                    'statut_id' => $user->statut_id ?? null,
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        // Rétro-compatibilité : chaque compte membre existant reste lié à sa
        // fiche d'origine, sans déplacement de données financières.
        if (Schema::hasTable('member_accounts') && Schema::hasColumn('member_accounts', 'member_id')) {
            $members = DB::table('members');
            $accounts = DB::table('member_accounts')->select('id', 'member_id')->get();
            foreach ($accounts as $account) {
                $associationId = $members->where('id', $account->member_id)->value('association_id');
                DB::table('member_account_members')->insertOrIgnore([
                    'member_account_id' => $account->id,
                    'user_id' => null,
                    'member_id' => $account->member_id,
                    'association_id' => $associationId,
                    'actif' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    private function relaxGlobalPhoneUniqueness(): void
    {
        $this->scopeUniqueByAssociation('telephone', 'members_association_telephone_unique');
        $this->scopeUniqueByAssociation('email', 'members_association_email_unique');
    }

    private function scopeUniqueByAssociation(string $column, string $indexName): void
    {
        foreach (Schema::getIndexes('members') as $index) {
            if (($index['unique'] ?? false)
                && ($index['columns'] ?? []) === [$column]
                && ($index['name'] ?? null) !== $indexName
            ) {
                Schema::table('members', fn (Blueprint $table) => $table->dropIndex($index['name']));
            }
        }

        $hasComposite = collect(Schema::getIndexes('members'))
            ->contains(fn (array $index) => ($index['columns'] ?? []) === ['association_id', $column]);

        if ($hasComposite) {
            return;
        }

        $duplicates = DB::table('members')
            ->select('association_id', $column)
            ->whereNotNull($column)
            ->groupBy('association_id', $column)
            ->havingRaw('COUNT(*) > 1')
            ->exists();

        if (! $duplicates) {
            Schema::table('members', fn (Blueprint $table) => $table->unique(['association_id', $column], $indexName));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('login_email_changes');
        Schema::dropIfExists('login_account_merges');
        Schema::dropIfExists('login_link_codes');
        Schema::dropIfExists('member_account_members');
        Schema::dropIfExists('user_association_memberships');

        foreach (['users', 'member_accounts'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'merged_into_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropColumn(['merged_into_id', 'deactivated_at']);
                });
            }
        }

        if (Schema::hasTable('members') && Schema::hasColumn('members', 'en_attente_rattachement')) {
            Schema::table('members', fn (Blueprint $table) => $table->dropColumn('en_attente_rattachement'));
        }
    }
};
