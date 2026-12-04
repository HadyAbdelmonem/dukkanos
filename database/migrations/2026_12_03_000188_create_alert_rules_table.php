<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Alert rules (F10.5, E10.6): one row per business per rule key,
// seeded from AlertRuleRegistry defaults. `thresholds` holds the
// rule's numbers (days / amount / percent) — rules whose
// condition IS the threshold (stock, credit limit, bounced
// cheque, below-cost) store an empty object.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->boolean('enabled')->default(true);
            $table->json('thresholds');
            $table->timestamps();

            $table->unique(['business_id', 'key'], 'alert_rules_business_key_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_rules');
    }
};
