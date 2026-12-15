<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.6: one row per (payment, document)
// allocation. The document types are the
// ERD's `sales_invoice` / `purchase_invoice`;
// their resolvers register in F7/F8. Two
// allocations from the same payment to the
// same document are merged into one row by
// the action.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->string('allocatable_type', 64);
            $table->string('allocatable_id', 64);
            $table->decimal('allocated_amount', 18, 4);
            $table->string('status', 16)->default('active');
            $table->foreignId('reversed_by_id')->nullable()->constrained('payment_allocations')->nullOnDelete();
            $table->timestamps();

            $table->index(['allocatable_type', 'allocatable_id'], 'payment_allocations_document_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_allocations');
    }
};
