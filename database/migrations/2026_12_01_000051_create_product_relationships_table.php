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

            // Explicit short name: the auto-generated
            // name is 75 characters, over MySQL's 64-char
            // identifier limit (same failure class as CI
            // run #9's product_prices error 1059).
            $table->unique(['business_id', 'product_id', 'related_product_id', 'type'], 'product_relationships_unique');
            $table->index(['business_id', 'product_id']);
            $table->index(['business_id', 'related_product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_relationships');
    }
};
