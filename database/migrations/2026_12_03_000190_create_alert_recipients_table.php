<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Alert recipients (F10.5): read/unread is per user, per alert.
// A recipient row is created at alert creation time for every
// subscribed + permitted member; `read_at` null means unread.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('alert_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->unique(['alert_id', 'user_id'], 'alert_recipients_alert_user_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_recipients');
    }
};
