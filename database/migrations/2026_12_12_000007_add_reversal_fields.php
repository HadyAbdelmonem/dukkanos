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
        $columns = [
            'purchase_invoices' => [
                'cancelled_at' => fn (Blueprint $table) => $table->timestamp('cancelled_at')->nullable(),
                'cancel_reason' => fn (Blueprint $table) => $table->string('cancel_reason', 500)->nullable(),
                'cancelled_by' => fn (Blueprint $table) => $table->unsignedBigInteger('cancelled_by')->nullable(),
                'reversal_journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('reversal_journal_entry_id')->nullable(),
            ],
            'stock_adjustments' => [
                'reversed_at' => fn (Blueprint $table) => $table->timestamp('reversed_at')->nullable(),
                'reversal_reason' => fn (Blueprint $table) => $table->string('reversal_reason', 500)->nullable(),
                'reversed_by' => fn (Blueprint $table) => $table->unsignedBigInteger('reversed_by')->nullable(),
                'reversal_journal_entry_id' => fn (Blueprint $table) => $table->unsignedBigInteger('reversal_journal_entry_id')->nullable(),
                'reversal_movement_id' => fn (Blueprint $table) => $table->unsignedBigInteger('reversal_movement_id')->nullable(),
            ],
        ];

        foreach ($columns as $tableName => $definitions) {
            foreach ($definitions as $column => $definition) {
                if (! Schema::hasColumn($tableName, $column)) {
                    Schema::table($tableName, $definition);
                }
            }
        }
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
