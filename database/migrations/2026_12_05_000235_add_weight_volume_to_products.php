<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Per-unit weight (kg) and volume (m3) on products (F14.5):
// the landed-cost allocation by weight and by volume needs
// them, and shipping quotes need them too.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->decimal('weight_kg', 18, 3)->default('0.000')->after('reorder_quantity');
            $table->decimal('volume_m3', 18, 6)->default('0.000000')->after('weight_kg');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['weight_kg', 'volume_m3']);
        });
    }
};
