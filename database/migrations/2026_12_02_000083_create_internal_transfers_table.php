<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.8: internal transfers between cash
// accounts. One row per transfer; the
// money moves as paired movements (F5.7)
// and balanced journals (F4.8) at dispatch
// and at receipt confirmation. Rows are
// never deleted — a reversal writes the
// opposite movements + journals and marks
// the transfer reversed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('from_account_id')->constrained('cash_accounts')->cascadeOnDelete();
            $table->foreignId('to_account_id')->constrained('cash_accounts')->cascadeOnDelete();
            $table->string('transfer_number', 32);
            $table->decimal('amount', 18, 4);
            $table->decimal('fee_amount', 18, 4)->default('0.0000');
            $table->string('currency', 3)->default('EGP');
            $table->boolean('in_transit')->default(false);
            $table->string('status', 32)->default('draft');
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('received_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('internal_transfers')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'transfer_number'], 'transfers_business_number_unique');
            $table->index(['business_id', 'status'], 'transfers_business_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_transfers');
    }
};
