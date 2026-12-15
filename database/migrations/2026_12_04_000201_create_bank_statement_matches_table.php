<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F11.4: one manual match of a statement line to a ledger
// movement. Both uniques enforce one-to-one: a line matches at
// most one movement, a movement matches at most one line.
// There is no auto-match code path anywhere (D3).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_matches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_statement_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_movement_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('matched_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_matches');
    }
};
