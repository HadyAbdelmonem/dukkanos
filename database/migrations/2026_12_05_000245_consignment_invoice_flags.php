<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.3: the sale knows its payable document (the
// consignment purchase invoice created at posting —
// D3), and a purchase invoice knows it IS one (so the
// purchase-return posting can take the consignment
// branch — D5). See docs/phase15/03-f15.3-plan.md.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->boolean('is_consignment')->default(false)->after('status');
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->foreignId('consignment_purchase_invoice_id')->nullable()->after('project_id')->constrained('purchase_invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consignment_purchase_invoice_id');
        });

        Schema::table('purchase_invoices', function (Blueprint $table): void {
            $table->dropColumn('is_consignment');
        });
    }
};
