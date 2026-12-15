<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\Expense;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Tax\Models\WithholdingRule;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The withholding base and the withheld amount (F13.2).
 *
 * The withholding is calculated on the NET amount, excluding
 * VAT (Decree 405/2018). The base is derived from the
 * payment's allocations: each allocated document contributes
 * its net-of-VAT × allocated/total. A sales invoice's net is
 * its subtotal; a purchase invoice's net is total − Σ line
 * tax (the allocated freight is part of the net — it is a
 * cost, not tax); an expense's net is total − tax. An
 * unallocated payment (an advance) has no document to derive
 * the net from, so its base is the total — the caller may
 * override the base in the request. A document type the
 * calculator does not know contributes its allocated amount
 * in full (never silently reduced).
 */
final class WithholdingCalculator
{
    /**
     * @param  list<array{allocatable_type: string, allocatable_id: string|int, allocated_amount: string}>  $allocations
     */
    public function baseFor(Business $business, array $allocations, BigDecimal $total, ?string $override = null): BigDecimal
    {
        if ($override !== null) {
            return BigDecimal::of($override);
        }

        if ($allocations === []) {
            return $total;
        }

        $base = BigDecimal::zero();

        foreach ($allocations as $allocation) {
            $allocated = BigDecimal::of($allocation['allocated_amount']);
            $net = $this->documentNet($business, $allocation['allocatable_type'], $allocation['allocatable_id']);

            if ($net === null) {
                $base = $base->plus($allocated);

                continue;
            }

            [$documentTotal, $documentNet] = $net;

            if ($documentTotal->isZero()) {
                $base = $base->plus($allocated);

                continue;
            }

            $base = $base->plus($documentNet->multipliedBy($allocated)->dividedBy($documentTotal, 10, RoundingMode::HalfUp));
        }

        return $base;
    }

    public function withheld(BigDecimal $base, WithholdingRule $rule): BigDecimal
    {
        return $base->multipliedBy(BigDecimal::of($rule->rate)->dividedBy('100', 10, RoundingMode::HalfUp))
            ->toScale(2, RoundingMode::HalfUp);
    }

    public function quarterStart(CarbonImmutable $date): CarbonImmutable
    {
        return $date->firstOfQuarter()->startOfDay();
    }

    /**
     * @return array{0: BigDecimal, 1: BigDecimal}|null the document's [total, net-of-VAT], or null when the type is unknown.
     */
    private function documentNet(Business $business, string $type, string|int $id): ?array
    {
        $businessId = (int) $business->getKey();

        if ($type === 'sales_invoice') {
            $invoice = SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->first();

            if ($invoice === null) {
                return null;
            }

            return [BigDecimal::of($invoice->total_amount), BigDecimal::of($invoice->subtotal_amount)];
        }

        if ($type === 'purchase_invoice') {
            $invoice = PurchaseInvoice::query()
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->first();

            if ($invoice === null) {
                return null;
            }

            $tax = BigDecimal::of($invoice->lines()->sum('tax_amount'));

            return [BigDecimal::of($invoice->total_amount), BigDecimal::of($invoice->total_amount)->minus($tax)];
        }

        if ($type === 'expense') {
            $expense = Expense::query()
                ->where('business_id', $businessId)
                ->where('id', $id)
                ->first();

            if ($expense === null) {
                return null;
            }

            return [
                BigDecimal::of($expense->total_amount),
                BigDecimal::of($expense->total_amount)->minus(BigDecimal::of($expense->tax_amount)),
            ];
        }

        return null;
    }
}
