<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Warehouses (F6.1): one row per physical
// warehouse, owned by one branch. Types:
// sellable, quarantine, damaged, in_transit
// (consignment arrives in Phase 15).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('branch_id')->constrained('branches')->restrictOnDelete();
            $table->string('name', 128);
            $table->string('warehouse_type', 20)->default('sellable');
            $table->string('status', 20)->default('active');
            $table->timestamps();

            $table->index(['business_id', 'branch_id']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
