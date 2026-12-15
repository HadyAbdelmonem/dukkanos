<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.1: the stock receipt created by posting
// a purchase invoice (one receipt per
// invoice in F7.1; F7.3 adds draft / partial
// receipts against an invoice). The receipt
// row is the document; the stock itself moves
// in `stock_movements` (source_type
// `purchase_invoice`).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('posted');
            $table->dateTime('received_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'purchase_receipts_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_receipts');
    }
};
