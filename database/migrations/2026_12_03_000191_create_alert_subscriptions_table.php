<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Alert subscriptions (F10.5): per-user, per-rule opt-out.
// Default is subscribed (enabled = true); a missing row is
// treated as subscribed by the evaluator, so members who
// joined before subscriptions existed still receive alerts.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('rule_key', 64);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'user_id', 'rule_key'], 'alert_subscriptions_business_user_rule_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_subscriptions');
    }
};
