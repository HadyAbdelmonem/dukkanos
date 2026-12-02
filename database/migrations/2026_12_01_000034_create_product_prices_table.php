<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_prices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->foreignId('price_list_id')->constrained()->cascadeOnDelete();
            $table->decimal('price', 18, 4);
            // Optional minimum selling price (floor) for this
            // unit+list price; null = no floor.
            $table->decimal('minimum_price', 18, 4)->nullable();
            $table->decimal('target_margin_percent', 18, 4)->nullable();
            // Quantity break: this row applies from min_quantity
            // upward; 1 = the base price.
            $table->decimal('min_quantity', 18, 3)->default(1);
            $table->timestamps();

            // Explicit short name: the auto-generated
            // name is 90 characters, over MySQL's 64-char
            // identifier limit (CI run #9 failed with
            // error 1059 on this line).
            $table->unique(['business_id', 'product_id', 'variant_id', 'unit_id', 'price_list_id', 'min_quantity'], 'product_prices_price_unique');
            $table->index(['product_id', 'unit_id', 'price_list_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_prices');
    }
};
