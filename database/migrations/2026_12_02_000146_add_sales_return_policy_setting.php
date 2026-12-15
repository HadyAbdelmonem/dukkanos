<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F8.9: the no-invoice sales-return policy
// for a business. linked_only (the default)
// refuses returns with no posted invoice;
// allow_unlinked permits them (reason +
// sales.return_unlinked permission still
// required). Deliberately separate from the
// purchase `return_policy` — the two are
// different fraud surfaces.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->string('sales_return_policy', 16)->default('linked_only')->after('deposit_fee_percent');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn(['sales_return_policy']);
        });
    }
};
