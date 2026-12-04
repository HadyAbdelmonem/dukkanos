<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The read-only maintenance lock taken during a restore (F12.11).
// While set, the tenant refuses writes with 423 (reads still work).
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dateTime('restore_lock_at')->nullable()->after('is_sandbox');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn('restore_lock_at');
        });
    }
};
