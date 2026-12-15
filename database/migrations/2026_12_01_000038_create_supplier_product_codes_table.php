<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_codes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            // Plain id, no FK until parties (F5) — same pattern as
            // products.default_supplier_id.
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('code');
            $table->timestamps();

            $table->unique(['business_id', 'product_id', 'code']);
            $table->index(['business_id', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_codes');
    }
};
