<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Collections auto-block (F9.6, E9.10): the days dimension of the
// credit block. When set, a credit sale is refused (or needs a
// manager override) when the customer's oldest overdue invoice is
// older than this many days. Null disables the rule entirely.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->unsignedInteger('collection_block_overdue_days')->nullable()->after('overdue_block_threshold');
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn('collection_block_overdue_days');
        });
    }
};
