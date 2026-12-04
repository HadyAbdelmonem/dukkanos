<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F9.2: drawer handovers. One row per handover: the outgoing
// holder counts and submits, the incoming holder counts and
// confirms. Rows are never edited or deleted — the full history
// stays visible even after the session locks.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_session_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('outgoing_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('incoming_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('outgoing_count', 18, 4);
            $table->decimal('incoming_count', 18, 4)->nullable();
            $table->dateTime('submitted_at');
            $table->dateTime('confirmed_at')->nullable();
            $table->string('status', 16)->default('pending');
            $table->timestamps();

            $table->index(['cash_session_id', 'status'], 'cash_handovers_session_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_session_handovers');
    }
};
