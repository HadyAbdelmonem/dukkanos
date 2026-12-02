<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Accounting periods (F4.3, ERD): monthly
// periods inside a fiscal year. Two periods
// cannot start on the same day; the generate
// Action also refuses any overlap.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounting_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('fiscal_year', 16);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('open');
            $table->timestamps();

            $table->unique(['business_id', 'period_start']);
            $table->index(['business_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_periods');
    }
};
