<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Stock balances (F6.2): the projection.
// One row per business/warehouse/product/
// variant. `variant_key` is the variant id
// or 0 for the base product: a unique
// index on a nullable column would allow
// duplicate null rows (MySQL and sqlite
// both), so the key column closes that
// gap. The balance row is only ever
// changed by RecordStockMovementAction —
// never by hand (F6.10 reconciles it).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->unsignedBigInteger('variant_key')->default(0);
            $table->decimal('on_hand', 18, 3)->default('0.000');
            $table->decimal('reserved', 18, 3)->default('0.000');
            $table->decimal('average_cost', 18, 4)->default('0.0000');
            $table->timestamps();

            $table->unique(['business_id', 'warehouse_id', 'product_id', 'variant_key'], 'stock_balances_key_unique');
            $table->index(['business_id', 'warehouse_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_balances');
    }
};
