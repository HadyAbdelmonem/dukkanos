<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor auth columns (F2.2, in-house TOTP).
 *
 * - `two_factor_secret`: Base32 secret, Laravel `encrypted` cast.
 * - `two_factor_recovery_codes`: bcrypt hashes of the 8 recovery
 *   codes, `encrypted:array` cast — plaintext is never stored.
 * - `two_factor_confirmed_at`: null until the user proves possession
 *   of the secret with a current code.
 * - `two_factor_last_verified_at`: unix timestamp of the last
 *   accepted TOTP counter (counter * 30) — the replay guard.
 * - `is_owner`: PROVISIONAL (F2.2 plan §0.8). Owner enforcement has
 *   no roles yet; F2.4 migrates `is_owner = true` users into the
 *   Owner role and drops this column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->unsignedBigInteger('two_factor_last_verified_at')->nullable();
            $table->boolean('is_owner')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'two_factor_last_verified_at',
                'is_owner',
            ]);
        });
    }
};
