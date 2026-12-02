<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.6: one row per method/account leg of a
// payment. The split amounts must sum to
// the payment total exactly (decimal math).
// `verification_status` is always
// `staff_recorded` in this phase — the
// system never claims a provider verified
// a wallet payment (E5.2).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_splits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 18, 4);
            $table->string('external_reference', 128)->nullable();
            $table->string('verification_status', 32)->default('staff_recorded');
            $table->timestamps();

            $table->index(['payment_method_id', 'external_reference'], 'payment_splits_reference_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_splits');
    }
};
