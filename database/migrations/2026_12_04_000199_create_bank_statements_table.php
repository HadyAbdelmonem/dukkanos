<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F11.4: a bank/wallet statement as the bank states it —
// the header (period + stated balances) plus its lines.
// Import and matching post NOTHING; the tie-out is a report.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_statements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->date('period_from');
            $table->date('period_to');
            $table->decimal('opening_balance', 18, 4);
            $table->decimal('closing_balance', 18, 4);
            $table->string('status', 16)->default('draft');
            $table->string('source_filename', 255)->nullable();
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'cash_account_id']);
            $table->index(['cash_account_id', 'period_from', 'period_to']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_statements');
    }
};
