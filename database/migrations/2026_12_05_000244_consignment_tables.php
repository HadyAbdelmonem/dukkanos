<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.3 consignment (see docs/phase15/03-f15.3-plan.md D2/D4):
// the receipt lines ARE the lots (quantity_remaining is the
// on-hand consignment stock per receipt line); consumptions
// record the FIFO draw of a sale; the returns take unsold
// stock back to the supplier. No journal ever posts for
// these tables — the stock is not ours.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('consignment_receipts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'cnr_business_doc_unique');
            $table->index(['business_id', 'supplier_id'], 'cnr_business_supplier_idx');
            $table->index(['business_id', 'warehouse_id'], 'cnr_business_warehouse_idx');
        });

        Schema::create('consignment_receipt_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consignment_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('quantity', 18, 3);
            $table->decimal('agreed_unit_cost', 18, 4);
            $table->decimal('quantity_remaining', 18, 3)->default('0.000');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['consignment_receipt_id', 'sort_order'], 'cnrl_receipt_sort_idx');
        });

        Schema::create('consignment_consumptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sales_invoice_line_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consignment_receipt_line_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 3);
            $table->decimal('agreed_unit_cost', 18, 4);
            $table->timestamps();

            $table->index(['sales_invoice_line_id'], 'cnc_line_idx');
            $table->index(['consignment_receipt_line_id'], 'cnc_lot_idx');
        });

        Schema::create('consignment_returns', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('document_number', 32);
            $table->string('status', 16)->default('draft');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'document_number'], 'cnt_business_doc_unique');
            $table->index(['business_id', 'supplier_id'], 'cnt_business_supplier_idx');
        });

        Schema::create('consignment_return_lines', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('consignment_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('consignment_receipt_line_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 18, 3);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['consignment_return_id', 'sort_order'], 'cntl_return_sort_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('consignment_return_lines');
        Schema::dropIfExists('consignment_returns');
        Schema::dropIfExists('consignment_consumptions');
        Schema::dropIfExists('consignment_receipt_lines');
        Schema::dropIfExists('consignment_receipts');
    }
};
