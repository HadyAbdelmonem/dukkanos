<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Businesses (F2.3). `owner_user_id` is the PROVISIONAL owner link
     * (plan §0.4): F2.4 migrates it into `business_members` (Owner role)
     * and drops the column. Businesses are archived via `status`, never
     * hard-deleted, so the FK is restrictOnDelete.
     */
    public function up(): void
    {
        Schema::create('businesses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('activity_preset');
            $table->string('base_currency', 3)->default('EGP');
            $table->string('timezone')->default('Africa/Cairo');
            $table->string('status')->default('active');
            $table->foreignId('owner_user_id')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index('owner_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('businesses');
    }
};
