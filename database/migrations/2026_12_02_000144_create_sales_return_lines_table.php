<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.9: the lines of a sales return. The
// value is the customer's money back
// (line_total, tax included); the cost is
// what the goods come back at (cost_snapshot
// per base unit — the original sale-line
// snapshot for a linked return, the current
// average cost for a no-invoice return).
// The journal reverses COGS at exactly this
// cost, so the two can never drift apart.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained('sales_returns')->cascadeOnDelete();
            $table->foreignId('sales_invoice_line_id')->nullable()->constrained('sales_invoice_lines')->nullOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 6)->default('1.000000');
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('cost_snapshot', 18, 4);
            $table->decimal('tax_amount', 18, 4)->default('0.0000');
            $table->decimal('line_total', 18, 4);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_return_lines');
    }
};
