<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessSettings;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockBalance;
use App\Modules\Inventory\Models\StockCostCorrection;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * The moving weighted average costing
 * service (F6.7). Called by
 * RecordStockMovementAction inside the
 * same transaction, after the movement
 * row exists and the new on-hand is
 * known — so every producer gets
 * correct costing for free.
 *
 * Direction comes from the sign of the
 * base quantity: a positive quantity
 * is a receipt (new cost enters the
 * average); a negative quantity is an
 * issue (at the current average, which
 * the service writes onto the
 * movement). The movement's unit_cost
 * carries the caller's semantics — a
 * linked return arrives with the
 * original sale-line cost, a no-invoice
 * return with the current average —
 * so both E6.6 return cases fall out
 * of the same receipt rule.
 *
 * A posted movement's cost is never
 * rewritten: a later receipt changes
 * the average going forward only.
 */
final class CostingService
{
    /**
     * The moving weighted average after
     * a receipt into a non-negative
     * balance. Pure — no database.
     */
    public static function weightedAverage(string $onHandBefore, string $averageBefore, string $quantity, string $unitCost): string
    {
        $onHand = BigDecimal::of($onHandBefore);
        $average = BigDecimal::of($averageBefore);
        $qty = BigDecimal::of($quantity);
        $cost = BigDecimal::of($unitCost);

        $newOnHand = $onHand->plus($qty);

        if ($newOnHand->isZero()) {
            return (string) $cost->toScale(4, RoundingMode::HalfUp);
        }

        return (string) $onHand->multipliedBy($average)
            ->plus($qty->multipliedBy($cost))
            ->dividedBy($newOnHand, 4, RoundingMode::HalfUp);
    }

    /**
     * Applies the costing consequences
     * of one just-created movement to
     * its balance row. `$onHandBefore`
     * is the on-hand before this
     * movement (the row's `on_hand` is
     * already updated by the caller).
     */
    public function apply(Business $business, StockMovement $movement, StockBalance $balance, string $onHandBefore, User $actor): void
    {
        $quantity = BigDecimal::of($movement->base_quantity);

        if ($quantity->isNegative()) {
            $this->applyIssue($balance, $movement, $onHandBefore, $quantity);

            return;
        }

        $this->applyReceipt($business, $balance, $movement, $onHandBefore, $quantity, $actor);
    }

    private function applyIssue(StockBalance $balance, StockMovement $movement, string $onHandBefore, BigDecimal $quantity): void
    {
        $average = BigDecimal::of($balance->average_cost);
        $onHand = BigDecimal::of($onHandBefore);

        // The portion issued beyond the
        // on-hand at issue time is
        // provisional (E6.8).
        $available = $onHand->isNegative() ? BigDecimal::zero() : $onHand;
        $provisionalPortion = $quantity->abs()->minus($available);

        if ($provisionalPortion->isNegative()) {
            $provisionalPortion = BigDecimal::zero();
        }

        $movement->update([
            'unit_cost' => (string) $average->toScale(4, RoundingMode::HalfUp),
            'is_provisional_cost' => ! $provisionalPortion->isZero(),
        ]);

        if ($provisionalPortion->isZero()) {
            return;
        }

        // Blend the provisional cost when
        // several provisional issues happen
        // at different averages.
        $oldQuantity = BigDecimal::of($balance->provisional_quantity ?? '0.000');
        $oldCost = BigDecimal::of($balance->provisional_cost ?? '0.0000');
        $newQuantity = $oldQuantity->plus($provisionalPortion);
        $newCost = $oldQuantity->multipliedBy($oldCost)
            ->plus($provisionalPortion->multipliedBy($average))
            ->dividedBy($newQuantity, 4, RoundingMode::HalfUp);

        $balance->update([
            'provisional_quantity' => (string) $newQuantity->toScale(3, RoundingMode::HalfUp),
            'provisional_cost' => (string) $newCost,
        ]);
    }

    private function applyReceipt(Business $business, StockBalance $balance, StockMovement $movement, string $onHandBefore, BigDecimal $quantity, User $actor): void
    {
        $receiptCost = BigDecimal::of($movement->unit_cost);
        $onHand = BigDecimal::of($onHandBefore);

        $this->correctProvisional($business, $balance, $movement, $quantity, $receiptCost, $actor);

        // A receipt into a negative
        // balance first fills the hole;
        // the balance after it has no
        // real stock history, so the new
        // average is the receipt cost.
        $newAverage = $onHand->isNegative()
            ? (string) $receiptCost->toScale(4, RoundingMode::HalfUp)
            : self::weightedAverage($onHandBefore, $balance->average_cost, (string) $quantity->toScale(3, RoundingMode::HalfUp), (string) $receiptCost->toScale(4, RoundingMode::HalfUp));

        $balance->update(['average_cost' => $newAverage]);
    }

    /**
     * When provisional-cost issues are
     * still outstanding, the receipt
     * corrects them: the difference
     * between the receipt's actual cost
     * and the provisional cost posts as
     * a balanced journal (Dr/Cr COGS ↔
     * inventory) and is recorded as a
     * StockCostCorrection. The original
     * provisional sale movement is
     * never edited.
     */
    private function correctProvisional(Business $business, StockBalance $balance, StockMovement $movement, BigDecimal $quantity, BigDecimal $receiptCost, User $actor): void
    {
        $provisionalQuantity = BigDecimal::of($balance->provisional_quantity ?? '0.000');

        if ($provisionalQuantity->isZero()) {
            return;
        }

        $correctable = $quantity->compareTo($provisionalQuantity) <= 0
            ? $quantity
            : $provisionalQuantity;

        $provisionalCost = BigDecimal::of($balance->provisional_cost);
        $amount = $correctable
            ->multipliedBy($receiptCost->minus($provisionalCost))
            ->toScale(4, RoundingMode::HalfUp);

        $remainingQuantity = $provisionalQuantity->minus($correctable);

        $balance->update([
            'provisional_quantity' => (string) $remainingQuantity->toScale(3, RoundingMode::HalfUp),
            'provisional_cost' => $remainingQuantity->isZero() ? '0.0000' : $balance->provisional_cost,
        ]);

        if ($amount->isZero()) {
            return;
        }

        $journal = $this->postCorrectionJournal($business, $movement, $amount, $actor);

        $correction = StockCostCorrection::create([
            'business_id' => $business->getKey(),
            'warehouse_id' => $movement->warehouse_id,
            'product_id' => $movement->product_id,
            'variant_id' => $movement->variant_id,
            'receipt_movement_id' => $movement->getKey(),
            'provisional_cost' => (string) $provisionalCost->toScale(4, RoundingMode::HalfUp),
            'actual_cost' => (string) $receiptCost->toScale(4, RoundingMode::HalfUp),
            'quantity' => (string) $correctable->toScale(3, RoundingMode::HalfUp),
            'amount' => (string) $amount,
            'journal_entry_id' => $journal->getKey(),
            'created_by' => $actor->getKey(),
        ]);

        AuditLogger::record('stock.cost_corrected', $correction, [
            'quantity' => (string) $correctable->toScale(3, RoundingMode::HalfUp),
            'amount' => (string) $amount,
        ], $actor, (int) $business->getKey());
    }

    /**
     * @return JournalEntry
     */
    private function postCorrectionJournal(Business $business, StockMovement $movement, BigDecimal $amount, User $actor)
    {
        $inventory = AccountMappingResolver::accountFor($business, 'inventory');
        $cogs = AccountMappingResolver::accountFor($business, 'cogs');

        if ($inventory === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory']),
            ]);
        }

        if ($cogs === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'cogs']),
            ]);
        }

        // F6.9 (ADR-006): the document is
        // derived from the receipt movement
        // — NO sequence lock is taken on
        // the receipt path at all (a
        // sequence allocated after the
        // balance lock would be a deadlock
        // cycle with the flows that allocate
        // their sequence first). One
        // correction per receipt movement is
        // already enforced by the engine's
        // (business, source_type, source_id)
        // unique index, so the derived
        // number is unique.
        $documentNumber = 'CC-'.$movement->getKey();

        $value = (string) $amount->abs()->toScale(4, RoundingMode::HalfUp);

        // Actual cost ABOVE provisional:
        // the goods really cost more than
        // the sale recorded — Dr COGS /
        // Cr inventory. Below provisional:
        // the opposite.
        $lines = $amount->isPositive()
            ? [
                ['gl_account_id' => (int) $cogs->getKey(), 'debit' => $value, 'credit' => '0'],
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => '0', 'credit' => $value],
            ]
            : [
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => $value, 'credit' => '0'],
                ['gl_account_id' => (int) $cogs->getKey(), 'debit' => '0', 'credit' => $value],
            ];

        return app(PostingService::class)->post(
            $business,
            'cost_correction',
            (int) $movement->getKey(),
            $documentNumber,
            $this->currency($business),
            '1',
            now()->toImmutable(),
            $lines,
            null,
            $actor,
        );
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
