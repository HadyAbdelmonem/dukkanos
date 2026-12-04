<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cheque allocations (F9.5, E9.8): one row per (cheque,
// document) allocation. A received cheque allocates to the
// customer's POSTED sales invoices and an issued cheque to the
// supplier's POSTED purchase invoices — the same shape as the
// F5.6 payment allocations, but a cheque is not a Payment
// (payment_allocations.payment_id is non-nullable), so the
// allocations live here. The invoice's outstanding drops by the
// active allocations: receiving a cheque settles the invoice
// at once, like a receipt, and a bounce/return/cancel reverses
// the rows, restoring the receivable. The allocatable_id is a
// string — the SQLite TEXT pitfall applies (cast ids).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cheque_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cheque_id')->constrained()->cascadeOnDelete();
            $table->string('allocatable_type', 64);
            $table->string('allocatable_id', 64);
            $table->decimal('allocated_amount', 18, 4);
            $table->string('status', 16)->default('active');
            $table->timestamps();

            $table->index(['allocatable_type', 'allocatable_id'], 'cheque_allocations_document_index');
            $table->index(['cheque_id', 'status'], 'cheque_allocations_cheque_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cheque_allocations');
    }
};
