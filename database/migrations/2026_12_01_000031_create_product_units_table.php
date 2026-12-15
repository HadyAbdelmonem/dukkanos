<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_units', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->restrictOnDelete();
            $table->string('unit_role');
            // How many base units one of this unit equals (the base
            // unit's own factor is exactly 1). DECIMAL(18,8).
            $table->decimal('conversion_factor', 18, 8);
            // Unit-level barcode (promised in the F3.1 plan §0.3).
            $table->string('barcode')->nullable();
            $table->timestamps();

            $table->unique(['product_id', 'unit_id']);
            $table->unique(['product_id', 'barcode']);
            $table->index(['product_id', 'unit_role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_units');
    }
};
