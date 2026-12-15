<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F7.6: a supplier's OFFERED price for a
// product — a quote, not a price paid.
// `verified` marks a staff-confirmed
// quote; invoice prices (the history)
// are never mixed into the quote
// averages. `price` is per the unit when
// one is given, per base unit otherwise.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('variant_id')->nullable()->constrained('product_variants')->restrictOnDelete();
            $table->foreignId('unit_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('price', 18, 4);
            $table->string('currency', 3);
            $table->boolean('verified')->default(false);
            $table->date('valid_from')->nullable();
            $table->date('valid_until')->nullable();
            $table->string('source', 16)->default('manual');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'product_id', 'supplier_id'], 'supplier_prices_lookup_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_prices');
    }
};
