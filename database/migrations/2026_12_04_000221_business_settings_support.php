<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Support contact + accountant reviewer + pilot attestations
// (F12.14). The contact fields are edited on the support page
// (SupportController::updateContacts), not on the settings form —
// they belong where the pilot checklist consumes them.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->string('support_contact_name', 255)->nullable();
            $table->string('support_contact_phone', 50)->nullable();
            $table->string('accountant_reviewer', 255)->nullable();
            $table->json('pilot_attestations')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', function (Blueprint $table): void {
            $table->dropColumn(['support_contact_name', 'support_contact_phone', 'accountant_reviewer', 'pilot_attestations']);
        });
    }
};
