<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cable-roll history (F3.12): append-only. Rows are
// never updated or deleted — there is no endpoint
// and no Action for it. `cut` and `cost_adjusted`
// are reserved for F6.12.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cable_roll_events', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('business_id')->constrained('businesses')->cascadeOnDelete();
            $table->foreignId('cable_roll_id')->constrained('cable_rolls')->cascadeOnDelete();
            $table->string('type', 20);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->decimal('length_m', 18, 3)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note', 500)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'cable_roll_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cable_roll_events');
    }
};
