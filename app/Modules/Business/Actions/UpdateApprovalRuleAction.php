<?php

declare(strict_types=1);

namespace App\Modules\Business\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\ApprovalRule;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Upsert one approval rule (F2.9, E2.7). Rules are business
 * settings in effect, so changing a threshold is audited with
 * before/after values.
 */
final class UpdateApprovalRuleAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        /** @var ApprovalRule|null $rule */
        $rule = ApprovalRule::query()
            ->where('business_id', $business->getKey())
            ->where('action', $data['action'])
            ->first();

        $changes = [];

        foreach (['threshold_amount', 'maker_checker', 'enabled'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $old = $rule?->getAttribute($field);

            // Normalise for comparison: the database returns the
            // decimal as a string and booleans as booleans.
            $new = $field === 'threshold_amount'
                ? ($data[$field] === null ? null : (string) $data[$field])
                : (bool) $data[$field];

            // "1000" and "1000.0000" are the same threshold — compare
            // decimals at scale 4, not as strings.
            $same = $field === 'threshold_amount' && $old !== null && $new !== null
                ? bccomp((string) $old, (string) $new, 4) === 0
                : $old === $new;

            if (! $same) {
                $changes[$field] = ['old' => $old, 'new' => $new];
            }
        }

        if ($rule === null) {
            /** @var ApprovalRule $rule */
            $rule = ApprovalRule::create([
                'business_id' => $business->getKey(),
                'action' => $data['action'],
                'threshold_amount' => $data['threshold_amount'] ?? null,
                'maker_checker' => $data['maker_checker'] ?? true,
                'enabled' => $data['enabled'] ?? true,
            ]);
        } else {
            $rule->update([
                'threshold_amount' => $data['threshold_amount'] ?? $rule->threshold_amount,
                'maker_checker' => $data['maker_checker'] ?? $rule->maker_checker,
                'enabled' => $data['enabled'] ?? $rule->enabled,
            ]);
        }

        AuditLogger::record('approval_rules.updated', $rule, $changes, $actor, $business->getKey());

        return $rule;
    }
}
