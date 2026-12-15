<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parties/Finance Batch C: the note/date fields the ERP
// references carry and the audit flagged missing — a cash
// session opening note and close variance reason (Odoo cash
// control), an internal transfer date and reversal reason
// (ERPNext/Zoho). All nullable header data; nothing
// accounting reads them, no policy is implied. Flagged for
// review: transfer_date is the document date only — money
// still moves at dispatch/receipt, never on this date.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->string('opening_note', 1000)->nullable()->after('float_amount');
            $table->string('variance_reason', 1000)->nullable()->after('variance');
        });

        Schema::table('internal_transfers', function (Blueprint $table) {
            $table->date('transfer_date')->nullable()->after('transfer_number');
            $table->string('reversal_reason', 1000)->nullable()->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('cash_sessions', function (Blueprint $table) {
            $table->dropColumn(['opening_note', 'variance_reason']);
        });

        Schema::table('internal_transfers', function (Blueprint $table) {
            $table->dropColumn(['transfer_date', 'reversal_reason']);
        });
    }
};
