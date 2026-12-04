<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner digest deliveries (F10.7, E10.8): the idempotency
// record AND the history. One row per (business, user,
// frequency, period_from) — the unique key is what stops
// a period from ever being sent twice. `payload` freezes
// the numbers at send time; `whatsapp_text` freezes the
// share-ready text. Full email HTML is NOT stored — the
// show page re-renders it from the payload.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digest_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 10);
            $table->date('period_from');
            $table->date('period_to');
            $table->string('channel', 16)->default('email');
            $table->string('status', 16);
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->string('subject', 255);
            $table->text('whatsapp_text');
            $table->json('payload');
            $table->timestamps();

            $table->unique(
                ['business_id', 'user_id', 'frequency', 'period_from'],
                'digest_deliveries_business_user_freq_from_unique',
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digest_deliveries');
    }
};
