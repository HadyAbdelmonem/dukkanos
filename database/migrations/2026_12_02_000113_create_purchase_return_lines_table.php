<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.5: one line per purchase return.
// `cost_snapshot` is the cost per BASE
// unit the goods leave at — the original
// invoice line's cost snapshot for a
// linked return, the current average
// cost for a no-invoice return.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_invoice_line_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8);
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('cost_snapshot', 18, 4);
            $table->decimal('tax_amount', 18, 2)->default('0.00');
            $table->decimal('line_total', 18, 4)->default('0.0000');
            $table->timestamps();

            $table->index(['purchase_return_id', 'product_id'], 'purchase_return_lines_key_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_lines');
    }
};
