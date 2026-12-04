<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.9: the F7.7 FK lands here. A supplier
// RMA can point at the sales return whose
// defective goods it sends back — resolved
// from `customer_return_reference` when it
// matches a posted sales return's document
// number. The string reference stays for
// manual / pre-system returns.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_rmas', function (Blueprint $table) {
            $table->foreignId('sales_return_id')->nullable()->after('customer_return_reference')->constrained('sales_returns')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('supplier_rmas', function (Blueprint $table) {
            $table->dropForeign(['sales_return_id']);
            $table->dropColumn('sales_return_id');
        });
    }
};
