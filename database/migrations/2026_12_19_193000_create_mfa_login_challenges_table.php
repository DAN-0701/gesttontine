<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mfa_login_challenges', function (Blueprint $table): void {
            $table->id();
            $table->string('account_type', 32);
            $table->unsignedBigInteger('account_id');
            $table->string('guard', 16);
            $table->char('token_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('expires_at');
            $table->string('decision', 20)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['account_type', 'account_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mfa_login_challenges');
    }
};
