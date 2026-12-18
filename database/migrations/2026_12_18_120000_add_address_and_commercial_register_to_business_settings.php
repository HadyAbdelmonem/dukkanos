<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shop's own address and commercial register number (18 Dec 2026):
 * they print in the header of every document when they are filled in,
 * and stay silent when they are not.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->string('address', 255)->nullable();
            $table->string('commercial_register', 50)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn(['address', 'commercial_register']);
        });
    }
};
