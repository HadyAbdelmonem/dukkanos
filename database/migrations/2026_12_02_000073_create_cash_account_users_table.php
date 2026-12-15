<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// F5.4: the assigned-users list of a cash
// account (who may use it). This is the
// master-data assignment — it is NOT the
// F2.9 permission scoping
// (member_roles.cash_account_id + the
// per-account cash_account.view gate), which
// stays exactly as built.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_account_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['cash_account_id', 'user_id'], 'cash_account_users_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_account_users');
    }
};
