<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesReturn;
use App\Modules\Sales\Services\SalesPricingService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Completes an exchange (F8.9, E8.15):
 * posts the exchange sale AND the return
 * in ONE transaction. The net due is
 * exact: R is the return total, N is the
 * new sale's recomputed total (the same
 * F8.1 computation the post itself runs,
 * in the same transaction, so the two can
 * never disagree). The return offsets
 * min(R, N) against the new invoice; the
 * customer pays max(0, N − R) in splits
 * at completion; the remainder (R − N,
 * when the return is worth more) stays as
 * credit on the old invoice. The credit
 * check judges the TRUE net credit
 * (total − payingNow − offset), so a
 * fully-offset exchange never trips it.
 * Retrying is safe: the checkout is
 * idempotent by key and the return post
 * refuses a second post.
 *
 * @param  array{idempotency_key: string, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null}  $data
 */
final class CompleteExchangeAction extends Action
{
    public function __construct(
        private readonly SalesPricingService $pricing,
    ) {}

    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var array{idempotency_key: string, splits?: list<array{payment_method_id: int, cash_account_id: int, amount: string, external_reference?: string|null}>, approval?: array{approver_email?: string|null, approver_password?: string|null, reason?: string|null}|null} $data */
        /** @var User $actor */
        [$business, $salesReturn, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('sales.return_not_draft'),
            ]);
        }

        $invoice = $salesReturn->exchangeInvoice;

        if ($invoice === null) {
            throw ValidationException::withMessages([
                'return' => trans('sales.exchange_no_sale'),
            ]);
        }

        if (! $invoice->isDraft()) {
            throw ValidationException::withMessages([
                'invoice' => trans('sales.exchange_sale_not_draft'),
            ]);
        }

        $lines = $invoice->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('sales.lines_empty'),
            ]);
        }

        $pricingLines = [];

        foreach ($lines as $line) {
            $pricingLines[] = [
                'product_id' => (int) $line->product_id,
                'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : 0,
                'unit_quantity' => (string) $line->unit_quantity,
                'discount_percent' => (string) $line->discount_percent,
                'is_tax_inclusive' => (bool) $line->is_tax_inclusive,
                'use_last_price' => (bool) $line->use_last_price,
                'cable_roll_id' => $line->cable_roll_id !== null ? (int) $line->cable_roll_id : null,
            ];
        }

        $computed = $this->pricing->compute(
            $business,
            $invoice->customer,
            $pricingLines,
            null,
            (string) $invoice->discount_amount,
            (bool) $invoice->is_tax_inclusive,
            CarbonImmutable::today(),
            $actor,
            (int) $invoice->warehouse_id,
        );

        $newTotal = BigDecimal::of($computed['total']);
        $returnTotal = BigDecimal::of($salesReturn->total_amount);

        $offset = $returnTotal->isLessThan($newTotal) ? $returnTotal : $newTotal;
        $extra = $newTotal->minus($offset);

        $splits = $data['splits'] ?? [];
        $paid = BigDecimal::zero();

        foreach ($splits as $split) {
            $paid = $paid->plus(BigDecimal::of((string) $split['amount']));
        }

        if ($paid->compareTo($extra) !== 0) {
            throw ValidationException::withMessages([
                'splits' => trans('sales.exchange_splits_must_match_net'),
            ]);
        }

        return DB::transaction(function () use ($business, $businessId, $salesReturn, $data, $actor, $invoice, $offset, $extra): SalesReturn {
            app(CheckoutSaleAction::class)($business, $invoice, [
                'idempotency_key' => (string) $data['idempotency_key'],
                'splits' => $data['splits'] ?? [],
                'approval' => $data['approval'] ?? null,
                'offset_amount' => (string) $offset->toScale(4, RoundingMode::HalfUp),
            ], $actor);

            $posted = app(PostSalesReturnAction::class)($business, $salesReturn->fresh(), [
                'settlement' => SalesReturn::SETTLEMENT_OFFSET,
                'applied_to_invoice_id' => (int) $invoice->getKey(),
            ], $actor);

            AuditLogger::record('sales.exchange_completed', $posted, [
                'document_number' => $posted->document_number,
                'invoice_number' => $invoice->document_number,
                'offset_amount' => (string) $offset->toScale(4, RoundingMode::HalfUp),
                'extra_collected' => (string) $extra->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $posted;
        });
    }
}
