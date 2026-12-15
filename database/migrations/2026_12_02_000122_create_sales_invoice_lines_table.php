<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.2: one line per sales invoice.
// `discount_percent` is the line's own
// discount rate; `discount_amount` is its
// computed amount; `allocated_discount_amount`
// is its share of the invoice-level discount
// (computed at posting, Section 2);
// `cost_snapshot` is the average cost per
// BASE unit at posting — the COGS value and
// the value the stock movement is stamped
// with (the F6.7 rule). `tax_amount` and
// `line_total` are computed at posting
// through the F8.1 engine, never trusted
// from the client. `cable_roll_id` links
// a cable line to the roll it was cut from
// (F6.12).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cable_roll_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8);
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_price', 18, 4);
            $table->decimal('discount_percent', 18, 4)->default(0);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('allocated_discount_amount', 18, 4)->default(0);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4);
            $table->decimal('cost_snapshot', 18, 4)->default(0);
            $table->boolean('is_tax_inclusive')->default(false);
            $table->timestamps();

            $table->index(['sales_invoice_id', 'product_id'], 'sales_invoice_lines_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_invoice_lines');
    }
};
