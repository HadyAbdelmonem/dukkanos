<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\LandedCost\Models\LandedCostAllocation;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Modules\Purchasing\Models\PurchaseReceiptLine;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts and cancels landed-cost documents (F14.5).
 *
 * Posting accrues the total to the document's supplier
 * (Dr Landed Cost Clearing / Cr Payables) and allocates it
 * across the linked receipt lines (Dr Inventory for the
 * still-on-hand portion + Dr COGS for the already-sold
 * portion / Cr Landed Cost Clearing), then moves each
 * affected weighted average by the inventory portion. The
 * clearing account nets to zero on posting.
 *
 * Cancelling reverses both journals exactly and restores
 * the averages pro-rata: the value still in stock is the
 * inventory portion × (on-hand now / on-hand at posting).
 */
final class LandedCostPostingService
{
    public function post(Business $business, LandedCostDocument $document, User $actor): LandedCostDocument
    {
        if (! $document->isDraft()) {
            throw ValidationException::withMessages([
                'document' => trans('landed_cost.not_draft'),
            ]);
        }

        if ((int) $document->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'document' => trans('landed_cost.foreign'),
            ]);
        }

        return DB::transaction(function () use ($business, $document, $actor): LandedCostDocument {
            $receiptIds = $document->documentReceipts()->pluck('purchase_receipt_id')->all();

            if ($receiptIds === []) {
                throw ValidationException::withMessages([
                    'receipts' => trans('landed_cost.no_receipts'),
                ]);
            }

            $receipts = PurchaseReceipt::query()
                ->where('business_id', $business->getKey())
                ->where('status', PurchaseReceipt::STATUS_POSTED)
                ->whereIn('id', $receiptIds)
                ->with(['invoice', 'lines.product'])
                ->orderBy('id')
                ->get();

            if ($receipts->count() !== count($receiptIds)) {
                throw ValidationException::withMessages([
                    'receipts' => trans('landed_cost.receipt_not_posted'),
                ]);
            }

            $lines = $receipts->flatMap(fn (PurchaseReceipt $receipt) => $receipt->lines)->sortBy('id')->values()->all();

            if ($lines === []) {
                throw ValidationException::withMessages([
                    'receipts' => trans('landed_cost.no_receipt_lines'),
                ]);
            }

            $total = BigDecimal::of((string) $document->total_amount);

            if (! $total->isPositive()) {
                throw ValidationException::withMessages([
                    'total' => trans('landed_cost.total_not_positive'),
                ]);
            }

            $keys = [];
            foreach ($lines as $line) {
                $keys[] = [
                    (int) $line->receipt->warehouse_id,
                    (int) $line->product_id,
                    $line->variant_id !== null ? (int) $line->variant_id : null,
                ];
            }

            StockBalanceLocker::lockKeys($business, $keys);

            $onHandByKey = [];
            foreach ($keys as [$warehouseId, $productId, $variantId]) {
                $key = $warehouseId.':'.$productId.':'.($variantId ?? 0);
                $balance = StockBalance::balanceFor((int) $business->getKey(), $warehouseId, $productId, $variantId);
                $onHandByKey[$key] = (string) $balance->on_hand;
            }

            $rows = app(LandedCostAllocator::class)->allocate($lines, (string) $total->toScale(4), $document->allocation_method, $onHandByKey);

            foreach ($rows as $row) {
                /** @var PurchaseReceiptLine $line */
                $line = $row['receipt_line'];

                LandedCostAllocation::create([
                    'landed_cost_document_id' => $document->getKey(),
                    'purchase_receipt_id' => $line->purchase_receipt_id,
                    'purchase_receipt_line_id' => $line->getKey(),
                    'product_id' => $line->product_id,
                    'variant_id' => $line->variant_id,
                    'warehouse_id' => $line->receipt->warehouse_id,
                    'received_quantity' => $row['received_quantity'],
                    'remaining_quantity' => $row['remaining_quantity'],
                    'sold_quantity' => $row['sold_quantity'],
                    'on_hand_at_posting' => $row['on_hand_at_posting'],
                    'basis_value' => $row['basis_value'],
                    'allocated_amount' => $row['allocated_amount'],
                    'inventory_amount' => $row['inventory_amount'],
                    'cogs_amount' => $row['cogs_amount'],
                ]);
            }

            $clearing = AccountMappingResolver::accountFor($business, 'landed_cost_clearing');
            $payables = AccountMappingResolver::accountFor($business, 'payables');
            $inventory = AccountMappingResolver::accountFor($business, 'inventory');
            $cogs = AccountMappingResolver::accountFor($business, 'cogs');

            foreach (['landed_cost_clearing' => $clearing, 'payables' => $payables, 'inventory' => $inventory, 'cogs' => $cogs] as $role => $account) {
                if ($account === null) {
                    throw ValidationException::withMessages([
                        'document' => trans('landed_cost.unmapped_role', ['role' => $role]),
                    ]);
                }
            }

            $totalString = (string) $total->toScale(4, RoundingMode::HalfUp);
            $inventoryTotal = BigDecimal::zero();
            $cogsTotal = BigDecimal::zero();

            foreach ($rows as $row) {
                $inventoryTotal = $inventoryTotal->plus(BigDecimal::of($row['inventory_amount']));
                $cogsTotal = $cogsTotal->plus(BigDecimal::of($row['cogs_amount']));
            }

            $now = CarbonImmutable::now();

            app(PostingService::class)->post(
                $business,
                'landed_cost_accrual',
                (int) $document->getKey(),
                $document->document_number,
                $business->base_currency,
                '1.0000',
                $now,
                [
                    ['gl_account_id' => (int) $clearing->getKey(), 'debit' => $totalString, 'credit' => '0.0000'],
                    ['gl_account_id' => (int) $payables->getKey(), 'debit' => '0.0000', 'credit' => $totalString],
                ],
                null,
                $actor,
            );

            $allocationLines = [];
            if ($inventoryTotal->isPositive()) {
                $allocationLines[] = ['gl_account_id' => (int) $inventory->getKey(), 'debit' => (string) $inventoryTotal->toScale(4, RoundingMode::HalfUp), 'credit' => '0.0000'];
            }
            if ($cogsTotal->isPositive()) {
                $allocationLines[] = ['gl_account_id' => (int) $cogs->getKey(), 'debit' => (string) $cogsTotal->toScale(4, RoundingMode::HalfUp), 'credit' => '0.0000'];
            }
            $allocationLines[] = ['gl_account_id' => (int) $clearing->getKey(), 'debit' => '0.0000', 'credit' => $totalString];

            app(PostingService::class)->post(
                $business,
                'landed_cost_allocation',
                (int) $document->getKey(),
                $document->document_number,
                $business->base_currency,
                '1.0000',
                $now,
                $allocationLines,
                null,
                $actor,
            );

            // Move each affected weighted average by its
            // inventory portion (no quantity change, so no
            // stock movement — the allocation rows are the
            // trail).
            $inventoryByKey = [];
            foreach ($rows as $row) {
                /** @var PurchaseReceiptLine $line */
                $line = $row['receipt_line'];
                $key = $line->receipt->warehouse_id.':'.$line->product_id.':'.($line->variant_id ?? 0);
                $inventoryByKey[$key] = ($inventoryByKey[$key] ?? BigDecimal::zero())->plus(BigDecimal::of($row['inventory_amount']));
            }

            foreach ($inventoryByKey as $key => $inventoryAmount) {
                [$warehouseId, $productId, $variantId] = explode(':', $key);
                $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouseId, (int) $productId, (int) $variantId === 0 ? null : (int) $variantId);
                $onHand = BigDecimal::of((string) $balance->on_hand);

                if ($onHand->isZero() || $inventoryAmount->isZero()) {
                    continue;
                }

                $newAverage = $onHand->multipliedBy(BigDecimal::of((string) $balance->average_cost))
                    ->plus($inventoryAmount)
                    ->dividedBy($onHand, 4, RoundingMode::HalfUp);

                $balance->update(['average_cost' => (string) $newAverage]);
            }

            $document->update([
                'status' => LandedCostDocument::STATUS_POSTED,
                'posted_at' => $now,
            ]);

            AuditLogger::record('landed_cost.posted', $document, [
                'document_number' => $document->document_number,
                'total_amount' => $totalString,
                'allocation_method' => $document->allocation_method,
            ], $actor, (int) $business->getKey());

            return $document->fresh();
        });
    }

    public function cancel(Business $business, LandedCostDocument $document, User $actor): LandedCostDocument
    {
        if (! $document->isPosted()) {
            throw ValidationException::withMessages([
                'document' => trans('landed_cost.not_posted'),
            ]);
        }

        if ((int) $document->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'document' => trans('landed_cost.foreign'),
            ]);
        }

        return DB::transaction(function () use ($business, $document, $actor): LandedCostDocument {
            $allocations = $document->allocations()->get();

            $keys = [];
            foreach ($allocations as $allocation) {
                $keys[] = [
                    (int) $allocation->warehouse_id,
                    (int) $allocation->product_id,
                    $allocation->variant_id !== null ? (int) $allocation->variant_id : null,
                ];
            }

            StockBalanceLocker::lockKeys($business, $keys);

            $now = CarbonImmutable::now();

            foreach (['landed_cost_accrual', 'landed_cost_allocation'] as $sourceType) {
                $journal = JournalEntry::query()
                    ->where('business_id', $business->getKey())
                    ->where('source_type', $sourceType)
                    ->where('source_id', $document->getKey())
                    ->where('status', JournalEntry::STATUS_POSTED)
                    ->first();

                if ($journal === null) {
                    continue;
                }

                $lines = [];
                foreach ($journal->lines as $line) {
                    $lines[] = [
                        'gl_account_id' => (int) $line->gl_account_id,
                        'debit' => (string) $line->credit,
                        'credit' => (string) $line->debit,
                    ];
                }

                app(PostingService::class)->post(
                    $business,
                    $sourceType.'_reversal',
                    (int) $document->getKey(),
                    $journal->document_number.'-R',
                    $business->base_currency,
                    '1.0000',
                    $now,
                    $lines,
                    $journal->branch_id,
                    $actor,
                );
            }

            // Restore the averages pro-rata: the value still in
            // stock is the inventory portion × (on-hand now /
            // on-hand at posting), capped at the current stock
            // value.
            $restoreByKey = [];
            foreach ($allocations as $allocation) {
                $key = $allocation->warehouse_id.':'.$allocation->product_id.':'.($allocation->variant_id ?? 0);
                $onHandAtPosting = BigDecimal::of((string) $allocation->on_hand_at_posting);

                $restore = $onHandAtPosting->isZero()
                    ? BigDecimal::zero()
                    : BigDecimal::of((string) $allocation->inventory_amount)
                        ->multipliedBy(BigDecimal::of((string) StockBalance::balanceFor((int) $business->getKey(), (int) $allocation->warehouse_id, (int) $allocation->product_id, $allocation->variant_id)->on_hand))
                        ->dividedBy($onHandAtPosting, 4, RoundingMode::HalfUp);

                $restoreByKey[$key] = ($restoreByKey[$key] ?? BigDecimal::zero())->plus($restore);
            }

            foreach ($restoreByKey as $key => $restore) {
                [$warehouseId, $productId, $variantId] = explode(':', $key);
                $balance = StockBalance::balanceFor((int) $business->getKey(), (int) $warehouseId, (int) $productId, (int) $variantId === 0 ? null : (int) $variantId);
                $onHand = BigDecimal::of((string) $balance->on_hand);

                if ($onHand->isZero() || $restore->isZero()) {
                    continue;
                }

                $stockValue = $onHand->multipliedBy(BigDecimal::of((string) $balance->average_cost));
                $restoreCapped = $restore->compareTo($stockValue) > 0 ? $stockValue : $restore;

                $newAverage = $stockValue->minus($restoreCapped)
                    ->dividedBy($onHand, 4, RoundingMode::HalfUp);

                $balance->update(['average_cost' => (string) $newAverage]);
            }

            $document->update(['status' => LandedCostDocument::STATUS_CANCELLED]);

            AuditLogger::record('landed_cost.cancelled', $document, [
                'document_number' => $document->document_number,
            ], $actor, (int) $business->getKey());

            return $document->fresh();
        });
    }
}
