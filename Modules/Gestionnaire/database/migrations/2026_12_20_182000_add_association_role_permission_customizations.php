<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('association_role_settings', function (Blueprint $table) {
            $table->boolean('permissions_customized')->default(false)->after('actif');
        });

        Schema::create('association_role_permissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('association_id')->constrained()->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['association_id', 'role_id', 'permission_id'], 'assoc_role_perm_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('association_role_permissions');

        Schema::table('association_role_settings', function (Blueprint $table) {
            $table->dropColumn('permissions_customized');
        });
    }
};
