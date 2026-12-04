<?php

declare(strict_types=1);

namespace App\Modules\Business\Support;

use App\Modules\Business\Models\CashAccountMovement;
use InvalidArgumentException;

/**
 * The day-close categories (F9.8, E9.13): every cash movement type
 * maps to exactly one category, so the close's lines sum exactly to
 * the day's net movement total — with ONE exception: the
 * sales-receipts / collections split is by allocation date, not by
 * type. The `sale_receipt` type exists but has NO producer in v1:
 * a checkout receipt is recorded as `customer_collection` (the
 * receipt is allocated to the invoice at sale time — see
 * RecordPaymentAction), exactly like a later collection. So
 * `DayCloseService` refines a `customer_collection` movement from
 * its payment's allocations (same-day invoice → sales receipts,
 * older invoice → collections, unallocated remainder → customer
 * advances); `forMovementType('customer_collection')` is only the
 * fallback when the payment cannot be resolved.
 *
 * Types with no producer in v1 are still mapped, by the meaning of
 * their name, and the unit test locks the mapping: `cash_deposit` /
 * `cash_withdrawal` are the deposit/withdrawal pair (in/out),
 * `purchase_payment` is a supplier-side outflow, `cheque_return`
 * reverses a receipt (a refund), `card_settlement` /
 * `wallet_settlement` are bank-bound settlement inflows, and
 * `employee_custody_settlement` never occurs (a settlement moves
 * no cash — F9.7) but belongs with the custody flows if it ever
 * does. `opening_balance` is NOT a flow and throws: the service
 * skips it before mapping. Fixed-asset flows (F11.5) have their
 * own categories: `asset_purchase` is a capital outflow and
 * `asset_disposal` is a sale receipt — neither is an operating
 * expense or other income in the day's summary.
 */
final class DayCloseCategory
{
    public const SALES_RECEIPTS = 'sales_receipts';

    public const COLLECTIONS = 'collections';

    public const CUSTOMER_ADVANCES = 'customer_advances';

    public const SUPPLIER_PAYMENTS = 'supplier_payments';

    public const EXPENSES = 'expenses';

    public const TAX_PAYMENTS = 'tax_payments';

    public const REFUNDS = 'refunds';

    public const TRANSFERS_IN = 'transfers_in';

    public const TRANSFERS_OUT = 'transfers_out';

    public const DRAWINGS = 'drawings';

    public const OTHER_INCOME = 'other_income';

    public const CAPITAL_INJECTIONS = 'capital_injections';

    public const EMPLOYEE_ADVANCES_ISSUED = 'employee_advances_issued';

    public const EMPLOYEE_ADVANCE_REPAYMENTS = 'employee_advance_repayments';

    public const CUSTODY_ISSUED = 'custody_issued';

    public const CUSTODY_RETURNED = 'custody_returned';

    public const CHEQUE_COLLECTIONS = 'cheque_collections';

    public const BANK_FEES = 'bank_fees';

    public const SETTLEMENTS = 'settlements';

    public const ADJUSTMENTS = 'adjustments';

    public const ASSET_PURCHASES = 'asset_purchases';

    public const ASSET_DISPOSALS = 'asset_disposals';

    /** @var list<string> */
    public const CATEGORIES = [
        self::SALES_RECEIPTS,
        self::COLLECTIONS,
        self::CUSTOMER_ADVANCES,
        self::SUPPLIER_PAYMENTS,
        self::EXPENSES,
        self::TAX_PAYMENTS,
        self::REFUNDS,
        self::TRANSFERS_IN,
        self::TRANSFERS_OUT,
        self::DRAWINGS,
        self::OTHER_INCOME,
        self::CAPITAL_INJECTIONS,
        self::EMPLOYEE_ADVANCES_ISSUED,
        self::EMPLOYEE_ADVANCE_REPAYMENTS,
        self::CUSTODY_ISSUED,
        self::CUSTODY_RETURNED,
        self::CHEQUE_COLLECTIONS,
        self::BANK_FEES,
        self::SETTLEMENTS,
        self::ADJUSTMENTS,
        self::ASSET_PURCHASES,
        self::ASSET_DISPOSALS,
    ];

    public static function forMovementType(string $type): string
    {
        return match ($type) {
            'sale_receipt' => self::SALES_RECEIPTS,
            'customer_collection' => self::COLLECTIONS,
            'customer_advance' => self::CUSTOMER_ADVANCES,
            'supplier_payment', 'purchase_payment', 'supplier_advance', 'cheque_payment' => self::SUPPLIER_PAYMENTS,
            'supplier_refund' => self::SUPPLIER_PAYMENTS,
            'expense_payout' => self::EXPENSES,
            // F13.2/F13.3: the tax remittances (withholding,
            // stamp duty) are tax payments, not operating
            // expenses.
            'withholding_remittance' => self::TAX_PAYMENTS,
            'stamp_duty_remittance' => self::TAX_PAYMENTS,
            'customer_refund', 'cheque_return' => self::REFUNDS,
            'internal_transfer_in', 'cash_deposit' => self::TRANSFERS_IN,
            'internal_transfer_out', 'cash_withdrawal' => self::TRANSFERS_OUT,
            'other_income' => self::OTHER_INCOME,
            'owner_drawing' => self::DRAWINGS,
            'capital_injection' => self::CAPITAL_INJECTIONS,
            'employee_advance_issue' => self::EMPLOYEE_ADVANCES_ISSUED,
            'employee_advance_repayment' => self::EMPLOYEE_ADVANCE_REPAYMENTS,
            'employee_custody_issue' => self::CUSTODY_ISSUED,
            'employee_custody_return', 'employee_custody_settlement' => self::CUSTODY_RETURNED,
            'cheque_collection' => self::CHEQUE_COLLECTIONS,
            'bank_fee', 'transfer_fee' => self::BANK_FEES,
            'card_settlement', 'wallet_settlement' => self::SETTLEMENTS,
            'approved_adjustment' => self::ADJUSTMENTS,
            'asset_purchase' => self::ASSET_PURCHASES,
            'asset_disposal' => self::ASSET_DISPOSALS,
            default => throw new InvalidArgumentException("Unknown day-close movement type: {$type}"),
        };
    }

    /** The movement types behind one category (for drill-down links). */
    /** @return list<string> */
    public static function movementTypesFor(string $category): array
    {
        $types = [];

        foreach (CashAccountMovement::TYPES as $type) {
            if ($type === 'opening_balance') {
                continue;
            }

            if (self::forMovementType($type) === $category) {
                $types[] = $type;
            }
        }

        return $types;
    }
}
