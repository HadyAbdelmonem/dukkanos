<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('brand_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name_ar');
            $table->string('name_en')->nullable();
            $table->text('search_text')->nullable();
            $table->string('sku');
            $table->string('barcode')->nullable();
            $table->string('product_type')->default('stock');
            $table->string('status')->default('active');
            $table->decimal('minimum_stock', 18, 3)->default(0);
            $table->decimal('reorder_quantity', 18, 3)->default(0);
            // Plain bigint, NO FK: the supplier entity lands with
            // parties (F5) / purchasing (F7); the FK is added there
            // (plan 01-f3.1-plan.md §0.5).
            $table->unsignedBigInteger('default_supplier_id')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'sku']);
            $table->unique(['business_id', 'barcode']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'category_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
