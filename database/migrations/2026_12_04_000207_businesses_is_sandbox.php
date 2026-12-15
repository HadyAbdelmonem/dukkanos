<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * F12.7 — sandbox (training) businesses. A sandbox business is a
     * normal tenant with this flag: tenant scoping already isolates
     * its documents from every live business, and the digest skips it.
     */
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->boolean('is_sandbox')->default(false)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn('is_sandbox');
        });
    }
};
