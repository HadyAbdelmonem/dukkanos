<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Tax rates (F3.9): per business, with effective dates.
// A rate's value and effective_from are immutable once
// created — changing a rate means creating a new one
// (the creation auto-closes the previous open-ended
// rate), so posted documents never change retroactively.
// No rate is seeded: rates must be verified against
// current official Egyptian rules and reviewed by an
// accountant (roadmap line 225).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->string('name');
            $table->decimal('rate', 5, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'is_active', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_rates');
    }
};
