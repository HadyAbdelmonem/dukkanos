<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F11.5: the fixed-asset register. One row per asset; the
// depreciation schedule is derived (monthly slice, last month
// takes the remainder), and posted depreciation lives in
// fixed_asset_depreciations. Book value is computed, never stored.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name', 200);
            $table->string('category', 32);
            $table->foreignId('asset_account_id')->constrained('chart_of_accounts')->cascadeOnDelete();
            $table->date('acquisition_date');
            $table->decimal('cost', 18, 4);
            $table->decimal('salvage_value', 18, 4)->default('0.0000');
            $table->unsignedInteger('useful_life_months');
            $table->string('status', 32)->default('active');
            $table->foreignId('acquisition_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->date('disposed_at')->nullable();
            $table->decimal('disposal_sale_amount', 18, 4)->nullable();
            $table->foreignId('disposal_journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
            $table->string('notes', 1000)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
