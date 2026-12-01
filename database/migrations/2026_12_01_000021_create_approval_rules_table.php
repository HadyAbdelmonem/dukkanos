<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Approval rules (F2.9, E2.7). One rule per (business,
     * action): a threshold amount at or above which the action
     * needs approval, and whether the approver must differ from
     * the maker. Actions are the roadmap's four examples
     * (cash_transfer, cash_payout, payment_reversal, adjustment);
     * later features may add their own action keys. Rules are
     * business settings in effect: changing one is audited
     * (approval_rules.updated) and the rules page is guarded by
     * business.settings.update.
     */
    public function up(): void
    {
        Schema::create('approval_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('action');
            $table->decimal('threshold_amount', 18, 4)->nullable();
            $table->boolean('maker_checker')->default(true);
            $table->boolean('enabled')->default(true);
            $table->timestamps();

            $table->unique(['business_id', 'action'], 'approval_rules_business_action_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_rules');
    }
};
