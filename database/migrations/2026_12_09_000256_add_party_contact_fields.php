<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Parties/Finance Batch B: the party-card fields the ERP
// references carry and the audit flagged missing — the
// customer's own main email (Odoo/SAP B1 partner card) and
// the supplier's bank account + group (Odoo/BC vendor card).
// All nullable free header data; nothing accounting reads
// them. Supplier group is a plain label (no supplier-group
// entity exists yet), flagged for review.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->string('bank_account', 128)->nullable()->after('tax_id');
            $table->string('group_name', 128)->nullable()->after('bank_account');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('email');
        });

        Schema::table('suppliers', function (Blueprint $table) {
            $table->dropColumn(['bank_account', 'group_name']);
        });
    }
};
