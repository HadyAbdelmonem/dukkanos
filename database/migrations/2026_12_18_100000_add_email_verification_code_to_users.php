<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Self-service sign-up (18 Dec 2026): a 6-digit code mailed to the
 * address, kept as a hash with its expiry. `email_verified_at`
 * (Laravel's own column) is the flag the login check reads.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email_verification_code', 255)->nullable()->after('email_verified_at');
            $table->timestamp('email_verification_expires_at')->nullable()->after('email_verification_code');
            $table->timestamp('email_verification_sent_at')->nullable()->after('email_verification_expires_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'email_verification_code',
                'email_verification_expires_at',
                'email_verification_sent_at',
            ]);
        });
    }
};
