<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.5: a purchase return, modelled on
// the ERD's SALES_RETURNS shape (the ERD
// has no purchase-return entity —
// recorded deviation). Linked to a posted
// purchase invoice by default; a
// no-invoice return needs the business
// setting `return_policy = allow_unlinked`
// (plus a reason). The disposition decides
// where the goods physically go — all
// three reduce the payable by the return's
// total.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('quarantine_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->string('return_type', 16);
            $table->string('disposition', 16);
            $table->text('reason')->nullable();
            $table->decimal('total_amount', 18, 4)->default('0.0000');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'purchase_returns_number_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_returns');
    }
};
