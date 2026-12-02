<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Shared\Concurrency\DeadlockRetry;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts per-product opening stock (F6.3):
 * each line becomes an `opening` movement
 * through RecordStockMovementAction
 * (source_type `opening_stock`), and the
 * total inventory value posts as ONE
 * balanced journal through the Phase 4
 * engine: Dr inventory (1310) / Cr opening
 * balance equity (3300). The movements
 * and the journal post in ONE transaction
 * — a failure leaves neither.
 *
 * A key (warehouse/product/variant) that
 * already has ANY movement refuses —
 * opening stock is a one-time act per key;
 * a correction is an adjustment (F6.4) or
 * a reversal (F6.2). Re-running the SAME
 * lines returns the original journal (the
 * F4.6 idempotency pattern); different
 * lines conflict.
 *
 * @param  list<array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, unit_cost: string}>  $lines
 */
final class PostOpeningStockAction extends Action
{
    protected function handle(mixed ...$args): JournalEntry
    {
        /** @var Business $business */
        /** @var list<array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, unit_cost: string}> $lines */
        /** @var User $actor */
        [$business, $lines, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_empty'),
            ]);
        }

        $normalized = $this->normalize($lines);

        // A re-run must not consume a fresh OST
        // number or write new movements: the
        // existing entry decides (the F4.6 pattern).
        // The per-key movement check runs only
        // when there is NO existing entry — a
        // re-run of the same lines has movements
        // by definition.
        $existing = JournalEntry::query()
            ->where('business_id', $businessId)
            ->where('source_type', 'opening_stock')
            ->where('source_id', $businessId)
            ->first();

        if ($existing !== null) {
            $this->guardRerun($business, $normalized, $existing);

            return $existing;
        }

        $this->guardNoPriorMovements($business, $normalized);

        return DeadlockRetry::run(fn () => DB::transaction(function () use ($business, $businessId, $normalized, $actor): JournalEntry {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'opening_stock', 'OST-', 4,
            );
            $documentNumber = 'OST-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            // F6.9: all balance locks in ONE
            // ascending pass, before any
            // movement is written.
            StockBalanceLocker::lockKeys($business, array_map(
                fn (array $line): array => [$line['warehouse_id'], $line['product_id'], $line['variant_id']],
                $normalized,
            ));

            $total = BigDecimal::zero();

            foreach ($normalized as $line) {
                $movement = app(RecordStockMovementAction::class)($business, [
                    'warehouse_id' => $line['warehouse_id'],
                    'product_id' => $line['product_id'],
                    'variant_id' => $line['variant_id'],
                    'movement_type' => StockMovement::TYPE_OPENING,
                    'source_type' => 'opening_stock',
                    'source_id' => $businessId,
                    'source_number' => $documentNumber,
                    'unit_quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                ], $actor);

                // The key has no prior movements, so the
                // balance row is fresh — its average cost
                // is this line's unit cost (F6.7 owns later
                // updates).
                StockBalance::query()
                    ->where('business_id', $businessId)
                    ->where('warehouse_id', $line['warehouse_id'])
                    ->where('product_id', $line['product_id'])
                    ->where('variant_key', $line['variant_id'] ?? 0)
                    ->update(['average_cost' => $line['unit_cost']]);

                $total = $total->plus(
                    BigDecimal::of($line['quantity'])->multipliedBy(BigDecimal::of($line['unit_cost']))
                        ->toScale(4, RoundingMode::HalfUp),
                );
            }

            $total = $total->toScale(4, RoundingMode::HalfUp);

            if ($total->isZero()) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_zero_total'),
                ]);
            }

            $inventory = AccountMappingResolver::accountFor($business, 'inventory');
            $equity = AccountMappingResolver::accountFor($business, 'opening_balance_equity');

            if ($inventory === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory']),
                ]);
            }

            if ($equity === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_unmapped_role', ['role' => 'opening_balance_equity']),
                ]);
            }

            return app(PostingService::class)->post(
                $business,
                'opening_stock',
                $businessId,
                $documentNumber,
                $this->currency($business),
                '1',
                now()->toImmutable(),
                [
                    ['gl_account_id' => (int) $inventory->getKey(), 'debit' => (string) $total, 'credit' => '0'],
                    ['gl_account_id' => (int) $equity->getKey(), 'debit' => '0', 'credit' => (string) $total],
                ],
                null,
                $actor,
            );
        }));
    }

    /**
     * Validates and normalizes the lines: one
     * line per key, positive quantities, non-
     * negative costs.
     *
     * @param  list<array{warehouse_id: int, product_id: int, variant_id?: int|null, quantity: string, unit_cost: string}>  $lines
     * @return list<array{warehouse_id: int, product_id: int, variant_id: int|null, quantity: string, unit_cost: string}>
     */
    private function normalize(array $lines): array
    {
        $seen = [];
        $normalized = [];

        foreach ($lines as $line) {
            $quantity = BigDecimal::of($line['quantity'])->toScale(3, RoundingMode::HalfUp);

            if ($quantity->isLessThanOrEqualTo(BigDecimal::zero())) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_quantity_positive'),
                ]);
            }

            $cost = BigDecimal::of($line['unit_cost'])->toScale(4, RoundingMode::HalfUp);

            if ($cost->isNegative()) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_cost_negative'),
                ]);
            }

            $variantId = $line['variant_id'] ?? null;
            $key = $line['warehouse_id'].'|'.$line['product_id'].'|'.($variantId ?? 0);

            if (isset($seen[$key])) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_duplicate_key'),
                ]);
            }

            $seen[$key] = true;

            $normalized[] = [
                'warehouse_id' => (int) $line['warehouse_id'],
                'product_id' => (int) $line['product_id'],
                'variant_id' => $variantId,
                'quantity' => (string) $quantity,
                'unit_cost' => (string) $cost,
            ];
        }

        return $normalized;
    }

    /**
     * A key with any prior movement refuses —
     * opening stock is a one-time act per key;
     * a correction is an adjustment (F6.4) or
     * a reversal (F6.2).
     *
     * @param  list<array{warehouse_id: int, product_id: int, variant_id: int|null, quantity: string, unit_cost: string}>  $normalized
     */
    private function guardNoPriorMovements(Business $business, array $normalized): void
    {
        foreach ($normalized as $line) {
            $hasMovement = StockMovement::query()
                ->where('business_id', $business->getKey())
                ->where('warehouse_id', $line['warehouse_id'])
                ->where('product_id', $line['product_id'])
                ->where('variant_id', $line['variant_id'])
                ->exists();

            if ($hasMovement) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_already_has_stock'),
                ]);
            }
        }
    }

    /**
     * A re-run of the SAME lines returns the
     * original journal; different lines
     * conflict (the F4.6 pattern).
     *
     * @param  list<array{warehouse_id: int, product_id: int, variant_id: int|null, quantity: string, unit_cost: string}>  $normalized
     */
    private function guardRerun(Business $business, array $normalized, JournalEntry $existing): void
    {
        $stored = StockMovement::query()
            ->where('business_id', $business->getKey())
            ->where('source_type', 'opening_stock')
            ->orderBy('id')
            ->get(['warehouse_id', 'product_id', 'variant_id', 'base_quantity', 'unit_cost']);

        if ($stored->count() !== count($normalized)) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_conflict'),
            ]);
        }

        foreach ($normalized as $i => $line) {
            $row = $stored[$i];

            if ((int) $row->warehouse_id !== $line['warehouse_id']
                || (int) $row->product_id !== $line['product_id']
                || (int) ($row->variant_id ?? 0) !== (int) ($line['variant_id'] ?? 0)
                || $row->base_quantity !== $line['quantity']
                || $row->unit_cost !== $line['unit_cost']
            ) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_conflict'),
                ]);
            }
        }
    }

    private function currency(Business $business): string
    {
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $business->getKey())
            ->first();

        return $settings !== null ? $settings->currency : 'EGP';
    }
}
