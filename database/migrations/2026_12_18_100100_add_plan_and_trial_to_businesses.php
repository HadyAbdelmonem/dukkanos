<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Free trial and permanent plan (18 Dec 2026).
 *
 * `trial_ends_at` null means the shop predates self-service sign-up
 * and is not on a trial: it keeps full access, exactly as before.
 * `plan_activated_at` non-null is the paid state; the warning stamps
 * make the two trial emails fire once each.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->timestamp('trial_ends_at')->nullable()->after('status');
            $table->timestamp('trial_warned_three_days_at')->nullable()->after('trial_ends_at');
            $table->timestamp('trial_warned_last_day_at')->nullable()->after('trial_warned_three_days_at');
            $table->timestamp('trial_ended_notified_at')->nullable()->after('trial_warned_last_day_at');
            $table->timestamp('plan_activated_at')->nullable()->after('trial_ended_notified_at');
            $table->unsignedBigInteger('plan_activated_by')->nullable()->after('plan_activated_at');
            $table->string('plan_note', 255)->nullable()->after('plan_activated_by');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn([
                'trial_ends_at',
                'trial_warned_three_days_at',
                'trial_warned_last_day_at',
                'trial_ended_notified_at',
                'plan_activated_at',
                'plan_activated_by',
                'plan_note',
            ]);
        });
    }
};
