<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.4: whether the line's price came from
// the customer's last sale price (one-click
// apply). The flag is stored on the line so
// the posting recomputation (F8.2) resolves
// the same price the draft was saved with —
// a request-only flag would silently revert
// to the price-list price at posting time.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            $table->boolean('use_last_price')->default(false)->after('is_tax_inclusive');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table) {
            $table->dropColumn('use_last_price');
        });
    }
};
