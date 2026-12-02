<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Stock movements (F6.2): the append-only
// ledger. One row per stock change, linked
// to its source document. There is no
// updated_at and no delete endpoint —
// corrections are new movements (see
// ReverseStockMovementAction).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('cable_roll_id')->nullable()->constrained('cable_rolls')->nullOnDelete();
            $table->string('movement_type', 32);
            $table->string('source_type', 64);
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('source_number', 64)->nullable();
            $table->foreignId('unit_id')->nullable()->constrained('units')->nullOnDelete();
            $table->decimal('unit_quantity', 18, 3);
            $table->decimal('conversion_factor_snapshot', 18, 8)->default('1.00000000');
            $table->decimal('base_quantity', 18, 3);
            $table->decimal('unit_cost', 18, 4)->default('0.0000');
            $table->foreignId('reversal_id')->nullable()->constrained('stock_movements')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();

            // Explicit short name: the generated name is 68 chars,
            // over MySQL's 64-char limit (the CI run #9 lesson).
            $table->index(['business_id', 'warehouse_id', 'product_id', 'variant_id'], 'stock_movements_key_index');
            $table->index(['business_id', 'source_type', 'source_id']);
            $table->index(['business_id', 'movement_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
