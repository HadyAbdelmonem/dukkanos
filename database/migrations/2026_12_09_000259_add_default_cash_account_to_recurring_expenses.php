<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Batch D (audit: RecurringExpenses had no default payment
// account): nullable default account suggested when paying a
// generated expense. Generation itself still never moves cash
// (E9.6) — this only records the intended account.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recurring_expenses', function (Blueprint $table) {
            $table->foreignId('default_cash_account_id')->nullable()->after('supplier_id')
                ->constrained('cash_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('recurring_expenses', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_cash_account_id');
        });
    }
};
