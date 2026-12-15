<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.6: the unified payment/receipt header.
// One row per payment document; the money
// moves in `payment_splits`, the document
// links in `payment_allocations`, and the
// unapplied credit is derived (total −
// active allocations) — it never touches
// revenue. The request hash is stored for
// the idempotency rule (E5.21) and never
// exposed in any response.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('payment_type', 16);
            $table->unsignedBigInteger('party_id')->nullable();
            $table->string('party_type', 32)->nullable();
            $table->decimal('total_amount', 18, 4);
            $table->string('currency', 3)->default('EGP');
            $table->decimal('exchange_rate', 18, 8)->default(1);
            $table->string('status', 16)->default('posted');
            $table->string('idempotency_key', 128);
            $table->string('request_hash', 64);
            $table->boolean('has_duplicate_reference')->default(false);
            $table->foreignId('reverses_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('reversed_by_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->foreignId('refunds_payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'payments_business_number_unique');
            $table->unique(['business_id', 'idempotency_key'], 'payments_business_key_unique');
            $table->index(['business_id', 'party_type', 'party_id'], 'payments_party_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
