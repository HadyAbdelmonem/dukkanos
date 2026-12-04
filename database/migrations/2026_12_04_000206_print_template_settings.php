<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F12.2 print template settings: the footer text printed at the
 * bottom of invoices/receipts, and the path of the uploaded logo
 * (public disk) shown in the A4 invoice header.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->string('print_footer_text', 500)->nullable();
            $table->string('print_logo_path', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn([
                'print_footer_text',
                'print_logo_path',
            ]);
        });
    }
};
