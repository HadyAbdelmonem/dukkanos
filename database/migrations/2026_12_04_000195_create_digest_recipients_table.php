<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner digest recipients (F10.7, E10.8): one row per
// (business, user). Opt-in — NO row means NO digest.
// `time` is HH:MM in the business timezone; `weekday`
// (0 = Sunday … 6 = Saturday) applies to weekly rows only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digest_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('frequency', 10);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->string('time', 5);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'user_id'], 'digest_recipients_business_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digest_recipients');
    }
};
