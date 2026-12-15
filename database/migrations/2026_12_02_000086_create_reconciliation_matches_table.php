<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.9: manual matching of ledger movements
// to statement lines (E5.17). Matching is
// manual, one movement at a time, by
// reference — there is NO auto-match code
// path: amount alone never confirms a match.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_movement_id')->constrained()->cascadeOnDelete();
            $table->string('statement_reference', 128);
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['cash_reconciliation_id', 'cash_account_movement_id'], 'reconciliation_matches_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_matches');
    }
};
