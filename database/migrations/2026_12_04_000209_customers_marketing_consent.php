<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Marketing consent flag for customers (F12.10, PDPL). No marketing
// sender exists in the app yet; any future sender MUST gate on it.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->boolean('marketing_consent')->default(false)->after('is_walk_in');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('marketing_consent');
        });
    }
};
