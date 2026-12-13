<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 21 (F21.3): device/login history beyond session expiry.
 *
 * One row per authenticated session, kept 90 days (pruned daily by
 * `login-history:prune`). The session reference is a SHA-256 hash
 * (P21-ADR-01): the raw session id is a bearer credential and is
 * never stored here or shown to another person. `business_id` is
 * the shop attribution decided at sign-in (shop address, else sole
 * active membership, else null) and is what scopes the shop
 * owner's view — another shop's rows are invisible to him.
 * No secret, token or password material is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('login_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('business_id')->nullable()->constrained()->nullOnDelete();
            $table->char('session_id_hash', 64)->unique();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('device_type', 20)->nullable();
            $table->string('browser', 40)->nullable();
            $table->string('os', 40)->nullable();
            $table->boolean('is_new_device')->default(false);
            $table->boolean('two_factor_required')->default(false);
            $table->timestamp('two_factor_satisfied_at')->nullable();
            $table->timestamp('logged_in_at');
            $table->timestamp('logged_out_at')->nullable();
            $table->string('ended_reason', 40)->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['user_id', 'logged_in_at'], 'login_history_user_time_idx');
            $table->index(['business_id', 'logged_in_at'], 'login_history_business_time_idx');
            $table->index('logged_in_at', 'login_history_retention_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('login_history');
    }
};
