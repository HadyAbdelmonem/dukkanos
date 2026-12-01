<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Product relationships (F3.11): substitute /
// complement / accessory / compatible / upgrade.
// One directed row per (business, product, related,
// type); the reader returns both directions (see
// RelatedProductsService). No FK to products: a
// merge (F3.6) archives the duplicate but never
// deletes it, so the row stays meaningful.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_relationships', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->foreignId('related_product_id')->constrained('products')->cascadeOnDelete();
            $table->string('type', 20);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'product_id', 'related_product_id', 'type']);
            $table->index(['business_id', 'product_id']);
            $table->index(['business_id', 'related_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relationships');
    }
};
