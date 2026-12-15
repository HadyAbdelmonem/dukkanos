<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->decimal('provisional_quantity', 18, 3)->default('0.000');
            $table->decimal('provisional_cost', 18, 4)->default('0.0000');
        });
    }

    public function down(): void
    {
        Schema::table('stock_balances', function (Blueprint $table): void {
            $table->dropColumn(['provisional_quantity', 'provisional_cost']);
        });
    }
};
