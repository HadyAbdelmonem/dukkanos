<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Batch D (audit: Payments/Create had no date): the business
// date of the receipt/payment. Nullable — rows recorded before
// this column (and callers that do not pass a date) keep
// meaning "recorded today", exactly as the engine behaved.
// When present it dates the journal, the cash movements, the
// FX rate lookup and the withholding period.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->date('payment_date')->nullable()->after('document_number');
            $table->index(['business_id', 'payment_date'], 'payments_business_date_index');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex('payments_business_date_index');
            $table->dropColumn('payment_date');
        });
    }
};
