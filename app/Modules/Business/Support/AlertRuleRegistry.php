<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\Alert;

/**
 * The alert rule registry (F10.5, E10.6): the single source
 * of truth for which rules exist, what they watch, how
 * severe they are, who may receive them, and what their
 * default thresholds are. Per-business `alert_rules` rows
 * are overrides seeded from these definitions; the
 * evaluator only ever fires rules listed here.
 *
 * A rule whose condition cannot be computed from v1 data
 * A rule with `available => false` and a reason shows greyed on the
 * rules page and the evaluator skips it. It is never faked.
 * (`backup_missed` was such a rule until F12.11 built backups; it
 * is available now.)
 *
 * @return list<array{key: string, severity: string, thresholds: array<string, int>, permission: string, entity_type: string, available: bool, unavailable_reason: string|null}>
 */
final class AlertRuleRegistry
{
    /** @return list<array{key: string, severity: string, thresholds: array<string, int>, permission: string, entity_type: string, available: bool, unavailable_reason: string|null}> */
    public static function definitions(): array
    {
        return [
            [
                'key' => 'low_stock',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => [],
                'permission' => 'stock.view',
                'entity_type' => 'product',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'out_of_stock',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'stock.view',
                'entity_type' => 'product',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'negative_stock',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'stock.view',
                'entity_type' => 'product',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'cheque_due',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['days' => 3],
                'permission' => 'cheques.view',
                'entity_type' => 'cheque',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'cheque_bounced',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'cheques.view',
                'entity_type' => 'cheque',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'credit_limit_exceeded',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => [],
                'permission' => 'collections.view',
                'entity_type' => 'customer',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'overdue_receivables',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => [],
                'permission' => 'collections.view',
                'entity_type' => 'customer',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'installment_due',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['days' => 3],
                'permission' => 'installments.manage',
                'entity_type' => 'installment_row',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'installment_overdue',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'installments.manage',
                'entity_type' => 'installment_row',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'supplier_payment_due',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['days' => 7],
                'permission' => 'purchase.view',
                'entity_type' => 'purchase_invoice',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'rma_open_too_long',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['days' => 14],
                'permission' => 'purchase.view',
                'entity_type' => 'supplier_rma',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'old_employee_custody',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['days' => 30],
                'permission' => 'custody.view',
                'entity_type' => 'employee_custody',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'high_count_variance',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['amount' => 100],
                'permission' => 'stock.view',
                'entity_type' => 'stock_count',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'large_discount',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['percent' => 20],
                'permission' => 'sales.view',
                'entity_type' => 'sales_invoice',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'below_cost_sale',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'sales.view_profit',
                'entity_type' => 'sales_invoice',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'cash_variance',
                'severity' => Alert::SEVERITY_WARNING,
                'thresholds' => ['amount' => 50],
                'permission' => 'cash_account.view',
                'entity_type' => 'cash_session',
                'available' => true,
                'unavailable_reason' => null,
            ],
            [
                'key' => 'backup_missed',
                'severity' => Alert::SEVERITY_CRITICAL,
                'thresholds' => [],
                'permission' => 'backup.manage',
                'entity_type' => 'backup',
                'available' => true,
                'unavailable_reason' => null,
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_column(self::definitions(), 'key');
    }

    /** @return array{key: string, severity: string, thresholds: array<string, int>, permission: string, entity_type: string, available: bool, unavailable_reason: string|null}|null */
    public static function definition(string $key): ?array
    {
        foreach (self::definitions() as $definition) {
            if ($definition['key'] === $key) {
                return $definition;
            }
        }

        return null;
    }

    public static function permissionFor(string $key): ?string
    {
        return self::definition($key)['permission'] ?? null;
    }
}
