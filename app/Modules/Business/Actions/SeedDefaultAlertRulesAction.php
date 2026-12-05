<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Modules\Business\Models\AlertRule;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Support\AlertRuleRegistry;

/**
 * Seeds the 17 default alert rules for a business (F10.5).
 * Idempotent: existing rule rows are left untouched, so a
 * business that already tuned a threshold never loses it.
 * Called by CreateBusinessAction and by the backfill
 * migration 000192. Subscriptions are NOT seeded here — a
 * missing subscription row means subscribed (see
 * AlertEvaluationService), so new and existing members are
 * subscribed by default without a row per member per rule.
 */
final class SeedDefaultAlertRulesAction
{
    public function __invoke(Business $business): void
    {
        foreach (AlertRuleRegistry::definitions() as $definition) {
            $thresholds = $definition['thresholds'];

            // old_employee_custody defaults to the business's
            // own setting (F9.7) at seed time; afterwards the
            // rule's own threshold is the source of truth.
            if ($definition['key'] === 'old_employee_custody') {
                $thresholds = ['days' => (int) ($business->settings->old_custody_alert_days ?? 30)];
            }

            AlertRule::query()->firstOrCreate(
                [
                    'business_id' => $business->getKey(),
                    'key' => $definition['key'],
                ],
                [
                    'enabled' => true,
                    'thresholds' => $thresholds,
                ],
            );
        }
    }
}
