<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach (['users', 'member_accounts'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                if (! Schema::hasColumn($tableName, 'temporary_password_expires_at')) {
                    $table->timestamp('temporary_password_expires_at')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'mfa_enabled')) {
                    $table->boolean('mfa_enabled')->default(false);
                }
                if (! Schema::hasColumn($tableName, 'mfa_code_hash')) {
                    $table->string('mfa_code_hash')->nullable();
                }
                if (! Schema::hasColumn($tableName, 'mfa_expires_at')) {
                    $table->timestamp('mfa_expires_at')->nullable();
                }
            });
        }

        if (Schema::hasTable('users')) {
            DB::table('users')
                ->whereNull('association_id')
                ->update(['mfa_enabled' => true]);
            DB::table('users')
                ->where('role', 'administrateur')
                ->update(['mfa_enabled' => true]);
            if (Schema::hasTable('roles') && Schema::hasColumn('users', 'role_id')) {
                DB::table('users')
                    ->whereIn('role_id', DB::table('roles')->whereRaw('LOWER(nom) = ?', ['administrateur'])->select('id'))
                    ->update(['mfa_enabled' => true]);
            }

            if (Schema::hasColumn('users', 'force_password_change')) {
                DB::table('users')
                    ->where('force_password_change', true)
                    ->whereNull('temporary_password_expires_at')
                    ->update(['temporary_password_expires_at' => now()->addHours(24)]);
            }
        }

        if (Schema::hasTable('member_accounts') && Schema::hasColumn('member_accounts', 'force_password_change')) {
            DB::table('member_accounts')
                ->where('force_password_change', true)
                ->whereNull('temporary_password_expires_at')
                ->update(['temporary_password_expires_at' => now()->addHours(24)]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (['users', 'member_accounts'] as $tableName) {
            if (! Schema::hasTable($tableName)) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table) use ($tableName): void {
                $columns = array_filter([
                    Schema::hasColumn($tableName, 'temporary_password_expires_at') ? 'temporary_password_expires_at' : null,
                    Schema::hasColumn($tableName, 'mfa_enabled') ? 'mfa_enabled' : null,
                    Schema::hasColumn($tableName, 'mfa_code_hash') ? 'mfa_code_hash' : null,
                    Schema::hasColumn($tableName, 'mfa_expires_at') ? 'mfa_expires_at' : null,
                ]);

                if ($columns !== []) {
                    $table->dropColumn($columns);
                }
            });
        }
    }
};
