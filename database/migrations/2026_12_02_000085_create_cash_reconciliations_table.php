<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.9: the cash reconciliation tool (E5.17).
// One row per reconciliation: the expected
// closing is the ledger balance (F5.7) at
// creation, the counted closing is entered
// by the user, the variance is counted −
// expected. Approving a non-zero variance
// posts the adjustment (a movement +
// journal through the reconciliation matrix
// rows); a zero variance completes with no
// movement and no journal.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->date('reconciliation_date');
            $table->decimal('expected_closing', 18, 4);
            $table->decimal('counted_closing', 18, 4);
            $table->decimal('variance', 18, 4);
            $table->string('status', 16)->default('draft');
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'cash_account_id', 'reconciliation_date'], 'reconciliations_account_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_reconciliations');
    }
};
