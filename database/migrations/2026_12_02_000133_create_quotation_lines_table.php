<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.7: one line of a quotation. Mirrors
// the sales invoice line (same pricing
// shape: the F8.1 engine prices it), minus
// the sale-time fields (no cost snapshot —
// nothing is issued; no cable roll — the
// roll is picked at invoice time; no last-
// price apply — a quotation is priced from
// the list).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_id')->constrained('quotations')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8)->default('1.00000000');
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 5, 2)->default('0.00');
            $table->decimal('discount_amount', 18, 4)->default('0.0000');
            $table->decimal('allocated_discount_amount', 18, 4)->default('0.0000');
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->decimal('line_total', 18, 4);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->timestamps();

            $table->index(['quotation_id', 'product_id'], 'quotation_lines_quotation_product_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_lines');
    }
};
