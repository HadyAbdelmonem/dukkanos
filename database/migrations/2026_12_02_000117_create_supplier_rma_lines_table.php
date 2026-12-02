<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.7: one line per defective product
// on an RMA. `cost_snapshot` is the
// invoice line's cost per base unit —
// the defective goods are valued at
// what they cost.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_rma_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_rma_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_line_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8)->default('1.00000000');
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('cost_snapshot', 18, 4);
            $table->string('defect_description', 500)->nullable();
            $table->string('serial_number', 128)->nullable();
            $table->timestamps();

            $table->index(['supplier_rma_id'], 'supplier_rma_lines_rma_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_rma_lines');
    }
};
