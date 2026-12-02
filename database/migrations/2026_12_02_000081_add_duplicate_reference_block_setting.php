<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.6: the duplicate-reference policy for
// payments — warn (default, the payment is
// recorded with `has_duplicate_reference`)
// or hard block (the payment is refused).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('duplicate_reference_block')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropColumn('duplicate_reference_block');
        });
    }
};
