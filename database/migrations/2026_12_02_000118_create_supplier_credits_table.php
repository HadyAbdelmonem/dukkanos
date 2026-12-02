<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.7: a supplier credit note — created
// by an RMA's Credited outcome only (no
// manual creation in F7.7). It reduces
// the payable: the F7.4 resolver nets
// the invoice's outstanding off it,
// the same way the F7.5 returns do.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_credits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_rma_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_number', 32)->unique();
            $table->decimal('amount', 18, 4);
            $table->string('currency', 3);
            $table->timestamp('posted_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'supplier_id'], 'supplier_credits_supplier_index');
            $table->index(['business_id', 'purchase_invoice_id'], 'supplier_credits_invoice_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_credits');
    }
};
