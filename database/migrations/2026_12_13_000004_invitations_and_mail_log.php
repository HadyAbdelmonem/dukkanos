<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 19 (Platform Roadmap v1, F19.1/F19.4, P19-ADR-01/02):
 *
 * - `business_invitations`: one row per invitation. The raw token
 *   exists only in the emailed link; `token_hash` (SHA-256) is all
 *   that is stored. No `users` row and no `business_members` row
 *   exists for an unknown email until acceptance. A pending
 *   invitation is one with accepted/revoked/replaced all null and
 *   `expires_at` in the future; the invite action replaces (never
 *   duplicates) the pending row for a business + email, which is
 *   how "unique pending per business + email" is enforced on both
 *   SQLite and MySQL (neither gets a portable partial unique index
 *   here — the action locks and replaces inside one transaction).
 * - `mail_logs`: proof of delivery attempts. `sent` means the
 *   message left the application through a real transport;
 *   `not_sent` means no real transport was configured (the `log`
 *   mailer, or `array` outside tests) and nothing was sent;
 *   `failed` means the transport was called and threw. A screen
 *   may never say "sent" for the other two.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_invitations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('email');
            $table->string('name')->nullable();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained('branches')->nullOnDelete();
            $table->foreignId('warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->foreignId('invited_by')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->foreignId('accepted_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('replaced_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->unsignedInteger('send_count')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'email']);
            $table->index(['email', 'accepted_at', 'revoked_at']);
        });

        Schema::create('mail_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->nullable()->constrained('businesses')->nullOnDelete();
            $table->foreignId('business_invitation_id')->nullable()
                ->constrained('business_invitations')->nullOnDelete();
            $table->string('recipient');
            $table->string('template');
            $table->string('status');
            $table->string('transport');
            $table->string('provider_message_id')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['recipient', 'status']);
            $table->index(['business_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_logs');
        Schema::dropIfExists('business_invitations');
    }
};
