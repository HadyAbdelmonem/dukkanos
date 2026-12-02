<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.5: configurable payment methods. Each
// method defines its display name, icon and
// color, active state, allowed transaction
// types, default destination account,
// branch restrictions, required
// reference/attachment flags, split
// eligibility, and whether recording it is
// manual staff entry (E5.2 — the system
// never claims a provider verified it).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('code', 64);
            $table->string('name_ar');
            $table->string('name_en');
            $table->string('icon', 64)->nullable();
            $table->string('color', 16)->nullable();
            $table->boolean('is_active')->default(true);
            $table->json('allowed_transaction_types')->nullable();
            $table->foreignId('default_account_id')->nullable()->constrained('cash_accounts')->nullOnDelete();
            $table->boolean('requires_reference')->default(false);
            $table->boolean('requires_attachment')->default(false);
            $table->boolean('split_eligible')->default(true);
            $table->boolean('is_manual_entry')->default(false);
            $table->json('branch_ids')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'code'], 'payment_methods_business_code_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
