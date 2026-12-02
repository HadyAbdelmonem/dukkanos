<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.7: the canonical append-only movement
// ledger. One row per money event on one
// cash account; the balance is opening +
// posted inflows − posted outflows, with
// the running balance determined by the
// posting sequence (id). Rows are never
// edited or deleted — a reversal writes a
// new row and marks the original reversed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_account_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->string('movement_number', 32);
            $table->string('direction', 8);
            $table->decimal('signed_amount', 18, 4);
            $table->string('currency', 3)->default('EGP');
            $table->string('movement_type', 64);
            $table->string('source_type', 64);
            $table->string('source_id', 64);
            $table->string('source_number', 64)->nullable();
            $table->unsignedBigInteger('counterparty_id')->nullable();
            $table->string('counterparty_type', 32)->nullable();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('external_reference', 128)->nullable();
            $table->dateTime('transaction_at');
            $table->dateTime('recorded_at');
            $table->string('posting_status', 16)->default('posted');
            $table->foreignId('reversal_id')->nullable()->constrained('cash_account_movements')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'movement_number'], 'cash_movements_business_number_unique');
            $table->index(['business_id', 'cash_account_id', 'id'], 'cash_movements_balance_index');
            $table->index(['source_type', 'source_id'], 'cash_movements_source_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_account_movements');
    }
};
