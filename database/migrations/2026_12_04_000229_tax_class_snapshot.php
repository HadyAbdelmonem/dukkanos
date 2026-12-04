<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F13.5: the tax class is snapshotted on every invoice line
// at creation (the F13.1 residual — the VAT return had no
// exempt / zero-rated NET breakdown because the lines did
// not carry their tax class). Old lines stay NULL — a null
// snapshot is never silently treated as standard; the
// breakdown derives their class from the product's CURRENT
// tax class and flags the result estimated.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table): void {
            $table->string('tax_class', 16)->nullable()->after('tax_amount');
        });

        Schema::table('purchase_invoice_lines', function (Blueprint $table): void {
            $table->string('tax_class', 16)->nullable()->after('tax_amount');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->string('tax_class', 16)->nullable()->after('tax_amount');
        });

        Schema::table('purchase_return_lines', function (Blueprint $table): void {
            $table->string('tax_class', 16)->nullable()->after('tax_amount');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoice_lines', function (Blueprint $table): void {
            $table->dropColumn('tax_class');
        });

        Schema::table('purchase_invoice_lines', function (Blueprint $table): void {
            $table->dropColumn('tax_class');
        });

        Schema::table('sales_return_lines', function (Blueprint $table): void {
            $table->dropColumn('tax_class');
        });

        Schema::table('purchase_return_lines', function (Blueprint $table): void {
            $table->dropColumn('tax_class');
        });
    }
};
