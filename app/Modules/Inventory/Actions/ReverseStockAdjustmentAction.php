<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Reverses a POSTED stock adjustment (Dec 2026).
 *
 * The adjustment is never edited or deleted: the reversal is a NEW
 * movement through the one stock-ledger writer plus a mirror of the
 * adjustment's own journal entry, and the record keeps its history
 * (status `reversed`, reason, actor, both reversal links).
 *
 * The journal is mirrored line by line from the adjustment's posted
 * entry, so a gain's Dr inventory / Cr adjustment becomes Cr inventory /
 * Dr adjustment at exactly the same amounts — the books go back to where
 * they were and nothing is recomputed at today's cost.
 *
 * Double reversal: the status guard plus an existing
 * `stock_adjustment_reversal` journal for the same adjustment both
 * refuse, and the movement reversal refuses a movement that already
 * carries a reversal.
 *
 * Refusals: a pending-approval adjustment (nothing posted yet), an
 * already-reversed one, and — through the stock ledger — a reversal that
 * would take stock below zero when the business does not allow negative
 * stock.
 *
 * @param  array{reason?: string}  $data
 */
final class ReverseStockAdjustmentAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var StockAdjustment $adjustment */
        /** @var array{reason?: string} $data */
        /** @var User $actor */
        [$adjustment, $data, $actor] = $args;

        $reason = trim((string) ($data['reason'] ?? ''));

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => trans('stock.reversal_reason_required'),
            ]);
        }

        $business = $adjustment->business;
        $businessId = (int) $business->getKey();

        return DB::transaction(function () use ($adjustment, $reason, $actor, $business, $businessId): StockAdjustment {
            $adjustment = StockAdjustment::query()
                ->where('business_id', $businessId)
                ->lockForUpdate()
                ->find($adjustment->getKey()) ?? $adjustment;

            if ($adjustment->status === StockAdjustment::STATUS_REVERSED) {
                throw ValidationException::withMessages([
                    'adjustment' => trans('stock.adjustment_already_reversed'),
                ]);
            }

            if ($adjustment->status !== StockAdjustment::STATUS_POSTED) {
                throw ValidationException::withMessages([
                    'adjustment' => trans('stock.adjustment_not_posted'),
                ]);
            }

            $alreadyReversed = JournalEntry::query()
                ->where('business_id', $businessId)
                ->where('source_type', 'stock_adjustment_reversal')
                ->where('source_id', $adjustment->getKey())
                ->exists();

            if ($alreadyReversed) {
                throw ValidationException::withMessages([
                    'adjustment' => trans('stock.adjustment_already_reversed'),
                ]);
            }

            $journal = null;

            $original = JournalEntry::query()
                ->where('business_id', $businessId)
                ->where('source_type', 'stock_adjustment')
                ->where('source_id', $adjustment->getKey())
                ->with('lines')
                ->first();

            if ($original !== null) {
                $journalLines = [];

                foreach ($original->lines as $line) {
                    $debit = BigDecimal::of((string) $line->debit)->toScale(4, RoundingMode::HalfUp);
                    $credit = BigDecimal::of((string) $line->credit)->toScale(4, RoundingMode::HalfUp);

                    $journalLines[] = [
                        'gl_account_id' => (int) $line->gl_account_id,
                        'debit' => (string) $credit,
                        'credit' => (string) $debit,
                    ];
                }

                if ($journalLines !== []) {
                    /** @var JournalEntry $journal */
                    $journal = app(PostingService::class)->post(
                        $business,
                        'stock_adjustment_reversal',
                        (int) $adjustment->getKey(),
                        $original->document_number,
                        (string) $original->currency,
                        (string) $original->exchange_rate,
                        CarbonImmutable::now(),
                        $journalLines,
                        $original->branch_id !== null ? (int) $original->branch_id : null,
                        $actor,
                    );
                }
            }

            $reversalMovement = null;

            if ($adjustment->stock_movement_id !== null) {
                $movement = StockMovement::query()
                    ->where('business_id', $businessId)
                    ->find($adjustment->stock_movement_id);

                if ($movement !== null) {
                    $reversalMovement = app(ReverseStockMovementAction::class)($business, $movement, $actor);
                }
            }

            $adjustment->update([
                'status' => StockAdjustment::STATUS_REVERSED,
                'reversed_at' => CarbonImmutable::now(),
                'reversal_reason' => $reason,
                'reversed_by' => $actor->getKey(),
                'reversal_journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                'reversal_movement_id' => $reversalMovement !== null ? $reversalMovement->getKey() : null,
            ]);

            AuditLogger::record('inventory.adjustment_reversed', $adjustment, [
                'quantity' => (string) $adjustment->quantity,
                'value' => (string) $adjustment->value,
                'reason' => $reason,
                'journal_entry_id' => $journal !== null ? $journal->getKey() : null,
                'movement_id' => $reversalMovement !== null ? $reversalMovement->getKey() : null,
            ], $actor, $businessId);

            return $adjustment->fresh();
        });
    }
}
