<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Alerts (F10.5, E10.6): one row per (business, rule, entity)
// while the condition holds. `dedup_key` is
// `{rule_key}:{entity_type}:{entity_id}` — the evaluator
// firstOrCreates among OPEN alerts only, so a re-fired
// condition after a resolution creates a NEW row (MySQL has
// no partial unique index, so dedup is service-enforced, not
// a DB unique). `url` is the stored deep link (a plain path
// under /businesses/{id}/, never external). `meta` carries
// the numbers for the list (on_hand, outstanding, age...) —
// never a cost figure (see the below-cost rule, D1 §1).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('alert_rule_id')->constrained()->cascadeOnDelete();
            $table->string('rule_key', 64);
            $table->string('severity', 16);
            $table->string('title_key', 128);
            $table->json('title_params')->nullable();
            $table->string('entity_type', 64)->nullable();
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->string('dedup_key', 255);
            $table->string('status', 16)->default('open');
            $table->dateTime('resolved_at')->nullable();
            $table->string('url', 512);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'dedup_key'], 'alerts_business_dedup_idx');
            $table->index(['business_id', 'status'], 'alerts_business_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alerts');
    }
};
