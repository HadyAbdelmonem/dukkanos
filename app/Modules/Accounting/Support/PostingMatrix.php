<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Support;

use App\Modules\Accounting\Models\ChartOfAccount;
use Illuminate\Validation\ValidationException;

/**
 * The posting matrix (F4.8, E4.7): the exact
 * Dr/Cr GL rule for every movement/payment
 * type. Each row names system ROLES, never
 * account IDs — the accounts resolve through
 * the F4.2 mappings at posting time, so the
 * matrix is configurable without code
 * changes. The rules are validated (§0.3 of
 * the plan): a transfer may only touch
 * asset-type roles (P&L neutral).
 *
 * Row shape: movement, method (nullable),
 * debit role, credit role, method_pair (the
 * transfer template), name_ar, name_en.
 */
final class PostingMatrix
{
    /**
     * Payment method => system role it posts to.
     *
     * @return array<string, string>
     */
    public static function methods(): array
    {
        return [
            'cash' => 'cashbox',
            'bank' => 'bank_account',
            'instapay' => 'instapay',
            'vodafone_cash' => 'vodafone_cash',
            'wallet' => 'wallet',
            'card_clearing' => 'card_clearing',
        ];
    }

    public static function roleForMethod(string $method): ?string
    {
        return self::methods()[$method] ?? null;
    }

    /**
     * @return list<array{movement: string, method: string|null, debit: string|null, credit: string|null, method_pair: bool, name_ar: string, name_en: string}>
     */
    public static function rows(): array
    {
        $m = self::methods();

        $rows = [];

        $add = function (string $movement, ?string $method, ?string $debit, ?string $credit, string $nameAr, string $nameEn, bool $pair = false) use (&$rows): void {
            $rows[] = [
                'movement' => $movement,
                'method' => $method,
                'debit' => $debit,
                'credit' => $credit,
                'method_pair' => $pair,
                'name_ar' => $nameAr,
                'name_en' => $nameEn,
            ];
        };

        // Sales (F8.1 calls these rows).
        $add('sale', 'credit', 'receivables', 'sales', 'بيع آجل', 'Credit sale');
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet', 'card_clearing'] as $method) {
            $add('sale', $method, $m[$method], 'sales', 'بيع', 'Sale');
        }

        // Sales returns and refunds.
        $add('sales_return', 'credit', 'sales_returns', 'receivables', 'مردود مبيعات آجل', 'Credit sales return');
        foreach (['cash', 'bank', 'card_clearing'] as $method) {
            $add('sales_return', $method, 'sales_returns', $m[$method], 'مردود مبيعات', 'Sales return');
        }
        foreach (['cash', 'bank', 'card_clearing'] as $method) {
            $add('refund', $method, 'sales_returns', $m[$method], 'استرداد عميل', 'Customer refund');
        }

        // Purchases (F7 calls these rows).
        $add('purchase', 'credit', 'inventory', 'payables', 'شراء آجل', 'Credit purchase');
        foreach (['cash', 'bank'] as $method) {
            $add('purchase', $method, 'inventory', $m[$method], 'شراء نقدي', 'Cash purchase');
        }

        // Receipts and payments.
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet', 'card_clearing'] as $method) {
            $add('customer_receipt', $method, $m[$method], 'receivables', 'تحصيل من عميل', 'Customer receipt');
        }
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet'] as $method) {
            $add('supplier_payment', $method, 'payables', $m[$method], 'دفع لمورد', 'Supplier payment');
        }

        // Expenses and fees (fees are separately expensed).
        foreach (['cash', 'bank', 'instapay', 'wallet'] as $method) {
            $add('expense', $method, 'expenses', $m[$method], 'مصروف', 'Expense');
        }
        // Fees are separately expensed (F4.8) — from any account
        // type, not only cash/bank: a transfer fee (F5.8) can be
        // charged on an InstaPay or wallet source too.
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet', 'card_clearing'] as $method) {
            $add('fee', $method, 'expenses', $m[$method], 'رسوم', 'Fee');
        }

        // Internal transfer — one template row: Dr
        // {destination method} / Cr {source method}.
        $add('internal_transfer', null, null, null, 'تحويل داخلي', 'Internal transfer', true);

        // The in-transit legs (F5.8, E5.15): at dispatch the money
        // sits in the in-transit clearing account (1440); at receipt
        // it lands on the destination. The destination is never
        // overstated before the receipt confirmation.
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet', 'card_clearing'] as $method) {
            $add('internal_transfer_dispatch', $method, 'in_transit', $m[$method], 'إرسال تحويل داخلي', 'Internal transfer dispatch');
            $add('internal_transfer_receive', $method, $m[$method], 'in_transit', 'استلام تحويل داخلي', 'Internal transfer receipt');
        }

        // Advances and their settlement.
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet'] as $method) {
            $add('customer_advance', $method, $m[$method], 'customer_advances', 'دفعة مقدمة من عميل', 'Customer advance');
        }
        $add('customer_advance_settlement', null, 'customer_advances', 'receivables', 'تسوية دفعة عميل', 'Customer advance settlement');
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet'] as $method) {
            $add('supplier_advance', $method, 'supplier_advances', $m[$method], 'دفعة مقدمة لمورد', 'Supplier advance');
        }
        $add('supplier_advance_settlement', null, 'payables', 'supplier_advances', 'تسوية دفعة مورد', 'Supplier advance settlement');

        // Cheque lifecycle.
        $add('cheque_received', null, 'cheques_under_collection', 'receivables', 'استلام شيك', 'Cheque received');
        $add('cheque_cleared', null, 'bank', 'cheques_under_collection', 'تحصيل شيك', 'Cheque cleared');
        $add('cheque_bounced', null, 'receivables', 'cheques_under_collection', 'ارتداد شيك', 'Cheque bounced');
        $add('cheque_issued', null, 'payables', 'cheques_payable', 'إصدار شيك', 'Cheque issued');
        $add('cheque_payable_cleared', null, 'cheques_payable', 'bank', 'صرف شيك مستحق', 'Cheque payable cleared');

        // Custody and employee advances.
        foreach (['cash', 'bank'] as $method) {
            $add('custody_given', $method, 'custody', $m[$method], 'عهدة موظف', 'Custody given');
        }
        $add('custody_settled', null, 'expenses', 'custody', 'تسوية عهدة', 'Custody settlement');
        $add('employee_advance', 'cash', 'employee_receivables', $m['cash'], 'سلفة موظف', 'Employee advance');
        $add('employee_advance_settled', null, 'expenses', 'employee_receivables', 'تسوية سلفة موظف', 'Employee advance settlement');

        // Card clearing settles to the bank.
        $add('card_settlement', null, 'bank', 'card_clearing', 'تسوية البطاقات', 'Card settlement');

        // Reconciliation adjustments (F5.9, E5.17): a shortage is
        // Dr 5410 / Cr the account; an overage is the reverse.
        foreach (['cash', 'bank', 'instapay', 'vodafone_cash', 'wallet', 'card_clearing'] as $method) {
            $add('reconciliation_shortage', $method, 'cash_reconciliation', $m[$method], 'تسوية عجز مطابقة', 'Reconciliation shortage');
            $add('reconciliation_overage', $method, $m[$method], 'cash_reconciliation', 'تسوية زيادة مطابقة', 'Reconciliation overage');
        }

        return $rows;
    }

    /**
     * @return array{movement: string, method: string|null, debit: string|null, credit: string|null, method_pair: bool, name_ar: string, name_en: string}|null
     */
    public static function row(string $movement, ?string $method = null): ?array
    {
        foreach (self::rows() as $row) {
            if ($row['movement'] === $movement && $row['method'] === $method) {
                return $row;
            }
        }

        // The transfer is a template row (method
        // null): any destination method matches it,
        // and the service builds the pair.
        foreach (self::rows() as $row) {
            if ($row['movement'] === $movement && $row['method_pair']) {
                return $row;
            }
        }

        return null;
    }

    /**
     * Validates the matrix (F4.8 §0.3): every
     * role exists, no row posts a role to
     * itself, every method role is asset-type
     * (so a transfer can never touch P&L), and
     * every movement the roadmap names exists.
     *
     * @param  list<array{movement: string, method: string|null, debit: string|null, credit: string|null, method_pair: bool, name_ar: string, name_en: string}>|null  $rows
     */
    public static function validate(?array $rows = null): void
    {
        $rows ??= self::rows();
        $known = collect(SystemAccountRole::roles())->pluck('allowed_types', 'key');

        foreach (self::methods() as $role) {
            if (! $known->has($role)) {
                throw ValidationException::withMessages([
                    'matrix' => "Unknown method role: {$role}.",
                ]);
            }

            if ($known->get($role) !== [ChartOfAccount::TYPE_ASSET]) {
                throw ValidationException::withMessages([
                    'matrix' => "Method role {$role} must be asset-type (P&L neutrality).",
                ]);
            }
        }

        foreach ($rows as $row) {
            if ($row['method_pair']) {
                continue;
            }

            foreach (['debit', 'credit'] as $side) {
                if (! $known->has((string) $row[$side])) {
                    throw ValidationException::withMessages([
                        'matrix' => "Unknown {$side} role in {$row['movement']}: {$row[$side]}.",
                    ]);
                }
            }

            if ($row['debit'] === $row['credit']) {
                throw ValidationException::withMessages([
                    'matrix' => "Row {$row['movement']} posts a role to itself.",
                ]);
            }
        }

        $required = [
            'sale', 'sales_return', 'purchase', 'customer_receipt', 'supplier_payment',
            'expense', 'refund', 'internal_transfer', 'internal_transfer_dispatch',
            'internal_transfer_receive', 'customer_advance',
            'customer_advance_settlement', 'supplier_advance', 'supplier_advance_settlement',
            'cheque_received', 'cheque_cleared', 'cheque_bounced', 'cheque_issued',
            'cheque_payable_cleared', 'custody_given', 'custody_settled', 'card_settlement', 'fee',
            'reconciliation_shortage', 'reconciliation_overage',
        ];

        $present = collect($rows)->pluck('movement')->unique()->all();

        foreach ($required as $movement) {
            if (! in_array($movement, $present, true)) {
                throw ValidationException::withMessages([
                    'matrix' => "Missing matrix movement: {$movement}.",
                ]);
            }
        }
    }
}
