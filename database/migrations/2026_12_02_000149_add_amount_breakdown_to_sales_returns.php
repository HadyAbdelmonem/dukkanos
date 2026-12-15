<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The return header and lines carry the
 * amount breakdown the show page and the
 * print view display (F8.9): the net value
 * and the tax on the header, the net value
 * and the restock cost on each line. The
 * builder already computes all four — they
 * were only not stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->decimal('subtotal_amount', 18, 4)->default('0.0000')->after('total_amount');
            $table->decimal('tax_amount', 18, 4)->default('0.0000')->after('subtotal_amount');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->decimal('value_amount', 18, 4)->default('0.0000')->after('line_total');
            $table->decimal('cost_amount', 18, 4)->default('0.0000')->after('value_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->dropColumn(['value_amount', 'cost_amount']);
        });

        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->dropColumn(['subtotal_amount', 'tax_amount']);
        });
    }
};
