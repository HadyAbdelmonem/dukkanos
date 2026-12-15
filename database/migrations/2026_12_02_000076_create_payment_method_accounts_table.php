<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.5: the allowed destination accounts
// of a payment method (the routing half).
// An empty list means every account of the
// business is allowed.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_method_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_method_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['payment_method_id', 'cash_account_id'], 'payment_method_accounts_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_method_accounts');
    }
};
