<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F15.2: link quotations, sales orders, sales invoices, sales
// returns and expenses to a project (D2). Payments link DERIVED
// through their allocations — no project_id on payments, so a
// receipt can never be double-counted against revenue.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('customer_id')->constrained()->nullOnDelete();
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->foreignId('project_id')->nullable()->after('supplier_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('sales_invoices', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('sales_returns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });

        Schema::table('expenses', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('project_id');
        });
    }
};
