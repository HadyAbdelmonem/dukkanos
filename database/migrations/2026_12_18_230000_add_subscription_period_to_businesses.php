<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Subscription period (18 Dec 2026).
 *
 * Activating a plan in the console now records the period it covers:
 * `subscription_starts_at` and `subscription_ends_at`. NULL end means
 * the shop was activated before this existed, so it keeps the old
 * behaviour (paid with no end date) and is never made read-only by
 * this feature.
 *
 * The two stamp columns make each reminder fire exactly once: three
 * days before the end, and on the end date itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->timestamp('subscription_starts_at')->nullable()->after('plan_note');
            $table->timestamp('subscription_ends_at')->nullable()->after('subscription_starts_at');
            $table->timestamp('subscription_warned_three_days_at')->nullable()->after('subscription_ends_at');
            $table->timestamp('subscription_warned_last_day_at')->nullable()->after('subscription_warned_three_days_at');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table): void {
            $table->dropColumn([
                'subscription_starts_at',
                'subscription_ends_at',
                'subscription_warned_three_days_at',
                'subscription_warned_last_day_at',
            ]);
        });
    }
};
