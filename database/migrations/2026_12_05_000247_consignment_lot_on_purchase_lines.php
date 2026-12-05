<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.3: a consignment purchase invoice line names the lot
// it was drawn from, so a customer return can reverse the
// payable lot by lot (see docs/phase15/03-f15.3-plan.md D5).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_invoice_lines', function (Blueprint $table): void {
            $table->foreignId('consignment_receipt_line_id')->nullable()->after('purchase_invoice_id')->constrained('consignment_receipt_lines')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_invoice_lines', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('consignment_receipt_line_id');
        });
    }
};
