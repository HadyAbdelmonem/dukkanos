<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cable rolls (F3.12): one row per physical roll/
// coil. Lengths are meters (DECIMAL(18,3)); money
// is DECIMAL(18,4). `warehouse_name` is a string
// until F6 converts it to a real warehouse FK;
// `supplier_id` is a plain int until F5.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cable_rolls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->string('roll_code', 32);
            $table->string('barcode', 64)->nullable();
            $table->decimal('original_length_m', 18, 3);
            $table->decimal('remaining_length_m', 18, 3);
            $table->decimal('total_cost', 18, 4);
            $table->decimal('cost_per_meter', 18, 4);
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->string('receipt_reference', 64)->nullable();
            $table->string('warehouse_name', 128);
            $table->string('status', 20)->default('available');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'roll_code']);
            $table->unique(['business_id', 'barcode']);
            $table->index(['business_id', 'product_id']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cable_rolls');
    }
};
