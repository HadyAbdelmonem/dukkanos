<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F9.2: physical cash sessions. One row per drawer shift: the
// float the cashier counted at open, the window's movements, the
// close count and its variance, and the review that locks it.
// A session never owns movements — it reads the account's ledger
// inside its window, so the ledger stays the single source of
// truth and a locked session's numbers cannot drift.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->string('session_number', 32);
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('current_holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('opened_at');
            $table->decimal('float_amount', 18, 4);
            $table->json('open_denominations')->nullable();
            $table->decimal('opening_balance', 18, 4);
            $table->string('status', 16)->default('open');
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at')->nullable();
            $table->string('close_mode', 16)->nullable();
            $table->decimal('counted_closing', 18, 4)->nullable();
            $table->json('close_denominations')->nullable();
            $table->decimal('expected_closing', 18, 4)->nullable();
            $table->decimal('variance', 18, 4)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('reviewed_at')->nullable();
            $table->text('review_reason')->nullable();
            $table->foreignId('adjustment_movement_id')->nullable()->constrained('cash_account_movements')->nullOnDelete();
            $table->foreignId('adjustment_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'session_number'], 'cash_sessions_number_unique');
            $table->index(['cash_account_id', 'status'], 'cash_sessions_acct_status_idx');
            $table->index(['business_id', 'cash_account_id', 'opened_at'], 'cash_sessions_window_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_sessions');
    }
};
