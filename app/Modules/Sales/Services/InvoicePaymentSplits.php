<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\CashAccount;
use App\Modules\Payments\Models\PaymentMethod;
use App\Modules\Sales\Models\SalesInvoice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Normalizes the split payments entered on
 * the sales invoice form (100 InstaPay, then
 * the rest Vodafone Cash, ...). Each split's
 * method + account must belong to the
 * business; the sum IS the paid amount —
 * a separately sent paid_amount that
 * disagrees is refused, never silently
 * reconciled. Full sum = cash, part sum =
 * partial, no splits keeps the legacy
 * payment type.
 */
final class InvoicePaymentSplits
{
    /**
     * @param  list<array{payment_method_id: int|string, cash_account_id: int|string, amount: int|string, external_reference?: string|null}>|null  $splits
     * @return array{splits: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference: string|null}>|null, paid: string}
     */
    public function normalize(int $businessId, ?array $splits, ?string $paidAmountInput): array
    {
        if ($splits === null || $splits === []) {
            return ['splits' => null, 'paid' => '0.0000'];
        }

        $normalized = [];
        $sum = BigDecimal::zero();

        foreach ($splits as $split) {
            $amount = BigDecimal::of((string) $split['amount']);

            if (! $amount->isPositive()) {
                throw ValidationException::withMessages([
                    'splits' => trans('sales.split_positive'),
                ]);
            }

            $method = PaymentMethod::query()
                ->where('business_id', $businessId)
                ->where('is_active', true)
                ->find((int) $split['payment_method_id']);

            if ($method === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_foreign'),
                ]);
            }

            $account = CashAccount::query()
                ->where('business_id', $businessId)
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->find((int) $split['cash_account_id']);

            if ($account === null) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_foreign'),
                ]);
            }

            if ($method->allowedAccounts()->count() > 0 && ! $method->allowedAccounts()->where('cash_accounts.id', $account->getKey())->exists()) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.account_not_allowed'),
                ]);
            }

            if ($account->allowed_methods !== null && ! in_array($method->code, $account->allowed_methods, true)) {
                throw ValidationException::withMessages([
                    'splits' => trans('payments.method_not_allowed_for_account'),
                ]);
            }

            $sum = $sum->plus($amount);
            $normalized[] = [
                'payment_method_id' => (int) $method->getKey(),
                'cash_account_id' => (int) $account->getKey(),
                'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                'external_reference' => ($split['external_reference'] ?? null) !== null && $split['external_reference'] !== ''
                    ? (string) $split['external_reference']
                    : null,
            ];
        }

        $paid = (string) $sum->toScale(4, RoundingMode::HalfUp);

        if ($paidAmountInput !== null && $paidAmountInput !== ''
            && ! BigDecimal::of($paidAmountInput)->isEqualTo($sum)) {
            throw ValidationException::withMessages([
                'splits' => trans('sales.splits_sum_mismatch'),
            ]);
        }

        return ['splits' => $normalized, 'paid' => $paid];
    }

    /**
     * Derive payment type from the splits sum
     * against the priced total. Overpaying via
     * splits is refused (change-due belongs to
     * the POS tender flow).
     */
    public function deriveType(string $paid, string $total): string
    {
        $paidDecimal = BigDecimal::of($paid);
        $totalDecimal = BigDecimal::of($total);

        if ($paidDecimal->isGreaterThan($totalDecimal)) {
            throw ValidationException::withMessages([
                'splits' => trans('sales.splits_over_total'),
            ]);
        }

        return $paidDecimal->isEqualTo($totalDecimal)
            ? SalesInvoice::PAYMENT_CASH
            : SalesInvoice::PAYMENT_PARTIAL;
    }
}
