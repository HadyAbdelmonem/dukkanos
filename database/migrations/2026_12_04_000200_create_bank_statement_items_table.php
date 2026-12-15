<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F11.4: one line of a bank/wallet statement. The amount is
// SIGNED (+ in, − out) exactly as the bank states it; matching
// requires a ledger movement with the same signed amount.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statement_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bank_statement_id')->constrained()->cascadeOnDelete();
            $table->date('occurred_on');
            $table->string('reference', 128)->nullable();
            $table->string('description', 500)->nullable();
            $table->decimal('amount', 18, 4);
            $table->timestamps();

            $table->index(['bank_statement_id', 'occurred_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statement_items');
    }
};
