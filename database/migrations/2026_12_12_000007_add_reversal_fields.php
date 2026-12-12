<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reversal fields (Dec 2026).
 *
 * A posted purchase invoice and a posted stock adjustment can now be
 * undone from the app. Neither document is edited or deleted: the
 * cancel posts a reversing journal entry (and a reversing stock
 * movement where stock moved), and these columns record who did it,
 * when, why, and which journal / movement carries the reversal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
        });

        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->timestamp('reversed_at')->nullable();
            $table->string('reversal_reason', 500)->nullable();
            $table->unsignedBigInteger('reversed_by')->nullable();
            $table->unsignedBigInteger('reversal_journal_entry_id')->nullable();
            $table->unsignedBigInteger('reversal_movement_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->dropColumn(['cancelled_at', 'cancel_reason', 'cancelled_by', 'reversal_journal_entry_id']);
        });

        Schema::table('stock_adjustments', function (Blueprint $table): void {
            $table->dropColumn(['reversed_at', 'reversal_reason', 'reversed_by', 'reversal_journal_entry_id', 'reversal_movement_id']);
        });
    }
};
