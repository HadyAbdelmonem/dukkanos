<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// End-of-day close header (F9.8, E9.13/E9.14): one close per business
// per Africa/Cairo calendar day. The close posts NOTHING — it is a
// report (the frozen snapshot lives on day_close_lines) plus a lock.
// `status` is open (draft, recomputable) or locked (frozen; a
// backdated posting on the locked date needs day_close.post_backdated).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('day_closes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 16)->default('open');
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('locked_at')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'date'], 'day_closes_business_date_unique');
            $table->index(['business_id', 'status', 'date'], 'day_closes_status_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('day_closes');
    }
};
