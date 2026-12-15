<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Identity\Models\User;

/**
 * The F10.2 report library index. A definition is static data:
 * id, group, basis, kind. `runner` reports are executed by
 * ReportService; `link` reports already exist as pages (the
 * library is their index, not a duplicate); `unavailable`
 * reports have no data source in v1 and are shown greyed out
 * with the reason instead of being faked (plan D9).
 */
final class ReportRegistry
{
    public const GROUP_SALES = 'sales';

    public const GROUP_PURCHASES = 'purchases';

    public const GROUP_INVENTORY = 'inventory';

    public const GROUP_AGING = 'aging';

    public const GROUP_PAYMENTS = 'payments';

    public const GROUP_CONDITIONAL = 'conditional';

    public const GROUP_FINANCIAL = 'financial';

    public const GROUP_ANTI_FRAUD = 'anti_fraud';

    public const GROUP_TAX = 'tax';

    public const BASIS_ACCRUAL = 'accrual';

    public const BASIS_CASH = 'cash';

    public const BASIS_POINT_IN_TIME = 'point_in_time';

    public const BASIS_COMPARISON = 'comparison';

    /**
     * @return list<array{id: string, group: string, basis: string, kind: string, url?: string, unavailable_reason?: string, profit?: bool, tax?: bool, installments?: bool, consignment?: bool}>
     */
    public static function definitions(): array
    {
        return [
            // Sales (accrual, posted documents).
            ['id' => 'sales_summary', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_branch', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_cashier', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            // Phase 20 (F20.6): by-user attribution reports; each
            // names the column it groups by.
            ['id' => 'sales_by_poster', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'quotations_by_user', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_orders_by_user', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_returns_by_user', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_customer', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_product', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_category', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'sales_by_payment_method', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'profit_by_product', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'profit_by_invoice', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'profit_by_customer', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'discounts', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'returns', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'price_variation', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            // Accrual vs cash, same period (F10.3, E10.2).
            ['id' => 'sales_cash_vs_accrual', 'group' => self::GROUP_SALES, 'basis' => self::BASIS_COMPARISON, 'kind' => 'runner'],
            // Purchases (accrual).
            ['id' => 'purchases_summary', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'purchases_by_supplier', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'purchases_by_user', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'purchase_returns_by_user', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'expenses_by_user', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'purchases_by_product', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'supplier_price_comparison', 'group' => self::GROUP_PURCHASES, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            // Inventory (point in time, except ABC which is period).
            ['id' => 'inventory_valuation', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'stock_adjustments_by_user', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'stock_movements_by_user', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'slow_movers', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'abc_analysis', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'dead_stock', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            // Aging (point in time).
            ['id' => 'customer_aging', 'group' => self::GROUP_AGING, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'supplier_aging', 'group' => self::GROUP_AGING, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            // Installment aging (F15.1): open rows of active
            // plans, gated on `installments.manage`.
            ['id' => 'installment_ageing', 'group' => self::GROUP_AGING, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'installments' => true],
            // Consignment (F15.3): on-hand lots + amounts due
            // to consignors, gated on `consignment.manage`.
            ['id' => 'consignment_stock', 'group' => self::GROUP_INVENTORY, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'consignment' => true],
            ['id' => 'consignment_due', 'group' => self::GROUP_AGING, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'consignment' => true],
            // Payments & accounts.
            ['id' => 'account_statement', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'link', 'url' => '/cash-accounts'],
            ['id' => 'movements_by_document', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'link', 'url' => '/cash/search'],
            ['id' => 'destination_breakdown', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'receipts_by_cashier', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'payments_by_confirmer', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'cash_by_user', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'transfers_by_user', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'unallocated_receipts', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'overpayments', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'reversed_payments', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'duplicate_reference_warnings', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'variances', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'transfers_in_transit', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'dormant_accounts', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'negative_accounts', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            // Conditional (Section 6).
            ['id' => 'warranty_claims', 'group' => self::GROUP_CONDITIONAL, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'delivery_performance', 'group' => self::GROUP_CONDITIONAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'unavailable', 'unavailable_reason' => 'reports.unavailable_delivery'],
            ['id' => 'promotion_usage', 'group' => self::GROUP_CONDITIONAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'unavailable', 'unavailable_reason' => 'reports.unavailable_promotion'],
            ['id' => 'unmatched_statement_items', 'group' => self::GROUP_PAYMENTS, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            // Sub-ledgers vs GL control accounts (F10.3, Phase 10
            // gate). Profit-gated as a whole: GL control balances
            // are management-level figures (plan D5).
            ['id' => 'gl_reconciliation', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'profit' => true],
            // Financial statements (F11.1). Profit-gated as a
            // whole (plan D4): a balance sheet without the
            // net-income line does not balance, and a trial
            // balance with revenue/expense rows stripped does
            // not show debits == credits.
            ['id' => 'trial_balance', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'general_ledger', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'journal_by_user', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'income_statement', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'balance_sheet', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'profit' => true],
            ['id' => 'cash_flow', 'group' => self::GROUP_FINANCIAL, 'basis' => self::BASIS_CASH, 'kind' => 'runner', 'profit' => true],
            // Anti-fraud & exception reports (F10.6). The
            // duplicate-reference report already exists under
            // payments — the library links to it instead of
            // duplicating it. Voided lines have no data source
            // in v1 (draft line edits are not recorded).
            ['id' => 'fraud_cancelled_invoices', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_discounts_by_cashier', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner'],
            ['id' => 'fraud_price_overrides', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_below_cost_sales', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'profit' => true],
            ['id' => 'fraud_returns_without_invoice', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_after_hours', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_cash_variances', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_duplicate_references', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_CASH, 'kind' => 'link', 'url' => '/reports/duplicate_reference_warnings'],
            ['id' => 'fraud_reversals_after_close', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_outside_session', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_CASH, 'kind' => 'runner'],
            ['id' => 'fraud_manual_stock_adjustments', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_price_cost_edits', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner', 'profit' => true],
            ['id' => 'fraud_archived_products', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_failed_logins', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_suspicion_scores', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'runner'],
            ['id' => 'fraud_voided_lines', 'group' => self::GROUP_ANTI_FRAUD, 'basis' => self::BASIS_POINT_IN_TIME, 'kind' => 'unavailable', 'unavailable_reason' => 'reports.unavailable_voided_lines'],
            // Tax reports (F13.5): the VAT return, the Form 41
            // withholding filing data and the stamp-duty
            // remittance. Flagged `tax` — they are gated on
            // `tax.manage`, never on `reports.view`.
            ['id' => 'tax_vat_return', 'group' => self::GROUP_TAX, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'tax' => true],
            ['id' => 'tax_form_41', 'group' => self::GROUP_TAX, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'tax' => true],
            ['id' => 'tax_stamp_duty', 'group' => self::GROUP_TAX, 'basis' => self::BASIS_ACCRUAL, 'kind' => 'runner', 'tax' => true],
        ];
    }

    /** @return array{id: string, group: string, basis: string, kind: string, url?: string, unavailable_reason?: string, profit?: bool, tax?: bool, installments?: bool, consignment?: bool}|null */
    public static function find(string $id): ?array
    {
        foreach (self::definitions() as $definition) {
            if ($definition['id'] === $id) {
                return $definition;
            }
        }

        return null;
    }

    /**
     * The library index for one viewer: profit reports are
     * absent without sales.view_profit (the F8.11 rule);
     * unavailable reports stay visible, greyed, with their
     * reason (plan D9/D12).
     *
     * @return list<array{id: string, group: string, basis: string, kind: string, url?: string, unavailable_reason?: string, profit?: bool, tax?: bool, installments?: bool, consignment?: bool}>
     */
    public static function visibleFor(User $viewer, Business $business, PermissionService $permissions): array
    {
        $canViewProfit = $permissions->userCan($viewer, $business, 'sales.view_profit');
        $canTax = $permissions->userCan($viewer, $business, 'tax.manage');
        $canInstallments = $permissions->userCan($viewer, $business, 'installments.manage');
        $canConsignment = $permissions->userCan($viewer, $business, 'consignment.manage');

        return array_values(array_filter(
            self::definitions(),
            fn (array $definition): bool => (($definition['profit'] ?? false) === false || $canViewProfit)
                && (($definition['tax'] ?? false) === false || $canTax)
                && (($definition['installments'] ?? false) === false || $canInstallments)
                && (($definition['consignment'] ?? false) === false || $canConsignment),
        ));
    }
}
