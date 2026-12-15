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
use App\Modules\Inventory\Models\StockAdjustment;
use App\Modules\Inventory\Models\StockMovement;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a stock adjustment (F6.4): ONE
 * movement through RecordStockMovementAction
 * (type `adjustment_in` for a gain,
 * `adjustment_out` for a loss, source_type
 * `stock_adjustment`, source_number
 * `ADJ-0001`) and ONE balanced journal
 * through the Phase 4 engine, in the same
 * transaction.
 *
 * The adjustment value is the signed
 * quantity × the balance row's average
 * cost (the cost at the moment of the
 * movement; F6.7 owns the costing, and a
 * zero average cost posts a zero-value
 * journal — the movement still lands, the
 * journal still balances).
 *
 * The journal (gain/loss):
 * - Gain: Dr inventory (1310) / Cr
 *   inventory adjustment (5300).
 * - Loss: the shortage side follows
 *   `business_settings.shortage_policy` —
 *   `business_loss` (the default): Dr
 *   inventory adjustment (5300) / Cr
 *   inventory (1310); `employee_receivable`:
 *   Dr employee receivables (1422) / Cr
 *   inventory (1310). The employee
 *   receivable is a TOTAL only — which
 *   employee owes it is F9.7's.
 */
final class PostStockAdjustmentAction extends Action
{
    protected function handle(mixed ...$args): StockAdjustment
    {
        /** @var StockAdjustment $adjustment */
        /** @var User $actor */
        [$adjustment, $actor] = $args;

        $business = $adjustment->business;
        $businessId = (int) $business->getKey();
        $quantity = BigDecimal::of($adjustment->quantity)->toScale(3, RoundingMode::HalfUp);

        return DB::transaction(function () use ($business, $businessId, $adjustment, $actor, $quantity): StockAdjustment {
            [$number] = app(DocumentNumberService::class)->nextRaw(
                $businessId, null, 'stock_adjustment', 'ADJ-', 4,
            );
            $documentNumber = 'ADJ-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);

            $movement = app(RecordStockMovementAction::class)($business, [
                'warehouse_id' => (int) $adjustment->warehouse_id,
                'product_id' => (int) $adjustment->product_id,
                'variant_id' => $adjustment->variant_id,
                'movement_type' => $quantity->isNegative() ? StockMovement::TYPE_ADJUSTMENT_OUT : StockMovement::TYPE_ADJUSTMENT_IN,
                'source_type' => 'stock_adjustment',
                'source_id' => (int) $adjustment->getKey(),
                'source_number' => $documentNumber,
                'unit_quantity' => (string) $quantity,
                'unit_cost' => $adjustment->unit_cost,
            ], $actor);

            $journal = $this->postJournal($business, $adjustment, $quantity, $documentNumber, $actor);

            $previousStatus = $adjustment->status;
            $adjustment->update([
                'status' => StockAdjustment::STATUS_POSTED,
                'stock_movement_id' => $movement->getKey(),
                'journal_entry_id' => $journal->getKey(),
            ]);

            AuditLogger::record('inventory.adjustment_posted', $adjustment, [
                'status' => ['old' => $previousStatus, 'new' => StockAdjustment::STATUS_POSTED],
                'posted_by' => $adjustment->posted_by,
                'document_number' => $documentNumber,
            ], $actor, $businessId);

            return $adjustment->fresh();
        });
    }

    private function postJournal(Business $business, StockAdjustment $adjustment, BigDecimal $quantity, string $documentNumber, User $actor): JournalEntry
    {
        $value = BigDecimal::of($adjustment->value)->toScale(4, RoundingMode::HalfUp)->abs();
        $inventory = AccountMappingResolver::accountFor($business, 'inventory');

        if ($inventory === null) {
            throw ValidationException::withMessages([
                'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory']),
            ]);
        }

        if ($quantity->isNegative()) {
            $debitRole = $this->shortageRole($business);
            $debit = AccountMappingResolver::accountFor($business, $debitRole);

            if ($debit === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_unmapped_role', ['role' => $debitRole]),
                ]);
            }

            $lines = [
                ['gl_account_id' => (int) $debit->getKey(), 'debit' => (string) $value, 'credit' => '0'],
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => '0', 'credit' => (string) $value],
            ];
        } else {
            $gain = AccountMappingResolver::accountFor($business, 'inventory_adjustment');

            if ($gain === null) {
                throw ValidationException::withMessages([
                    'lines' => trans('stock.opening_unmapped_role', ['role' => 'inventory_adjustment']),
                ]);
            }

            $lines = [
                ['gl_account_id' => (int) $inventory->getKey(), 'debit' => (string) $value, 'credit' => '0'],
                ['gl_account_id' => (int) $gain->getKey(), 'debit' => '0', 'credit' => (string) $value],
            ];
        }

        return app(PostingService::class)->post(
            $business,
            'stock_adjustment',
            (int) $adjustment->getKey(),
            $documentNumber,
            $this->currency($business),
            '1',
            now()->toImmutable(),
            $lines,
            null,
            $actor,
        );
    }

    private function shortageRole(Business $business): string
    {
        /** @var BusinessSettings|null $settings */
        $settings = BusinessSettings::query()
            ->where('business_id', $business->getKey())
            ->first();

        $policy = $settings !== null ? $settings->shortage_policy : BusinessSettings::SHORTAGE_BUSINESS_LOSS;

        return $policy === BusinessSettings::SHORTAGE_EMPLOYEE_RECEIVABLE
            ? 'employee_receivables'
            : 'inventory_adjustment';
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
