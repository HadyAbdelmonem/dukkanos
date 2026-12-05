<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Exchange rates (F14.1): one effective-dated rate per
// business per foreign currency. `rate` is units of the
// business base currency per 1 unit of the foreign
// currency (e.g. USD with base EGP: 1 USD = 48.50 EGP).
// Records are immutable once created — a rate change is
// a NEW record (the old one is closed), so posted
// documents never change retroactively (E14.1).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('exchange_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->char('currency', 3);
            $table->decimal('rate', 18, 8);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(
                ['business_id', 'currency', 'effective_from'],
                'exr_business_cur_from_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
    }
};
