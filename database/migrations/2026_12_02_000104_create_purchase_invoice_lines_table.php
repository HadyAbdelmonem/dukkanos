<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.1: one line per purchase invoice.
// `discount_amount` is the line's own
// discount; `allocated_discount_amount` is
// its share of the invoice-level discount
// (computed at posting); `allocated_freight_amount`
// is its share of the freight (by value or
// by quantity, Section 2 — the sum of the
// allocations equals the source freight
// exactly). `cost_snapshot` is the landed
// cost per BASE unit — the value posted as
// the stock movement's unit_cost (the F6.7
// rule: the costing service blends the
// movement's unit_cost against the base
// quantity). `tax_amount` and `line_total`
// are computed at posting through the F3.9
// seam, never trusted from the client.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_invoice_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8);
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_cost', 18, 4);
            $table->decimal('discount_amount', 18, 4)->default(0);
            $table->decimal('allocated_discount_amount', 18, 4)->default(0);
            $table->decimal('allocated_freight_amount', 18, 4)->default(0);
            $table->decimal('tax_amount', 18, 4)->default(0);
            $table->decimal('line_total', 18, 4);
            $table->decimal('cost_snapshot', 18, 4);
            $table->timestamps();

            $table->index(['purchase_invoice_id', 'product_id'], 'purchase_invoice_lines_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_invoice_lines');
    }
};
