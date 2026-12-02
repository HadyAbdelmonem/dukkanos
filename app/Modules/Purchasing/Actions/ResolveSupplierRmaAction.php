<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Actions\RecordStockMovementAction;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Models\SupplierCredit;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Modules\Purchasing\Models\SupplierRmaLine;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use App\Shared\Sequences\DocumentNumberService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resolve a SENT RMA (F7.7) — one of
 * the four outcomes:
 *
 * - Replaced: the replacement stocks in
 *   at the ORIGINAL cost (a like-for-like
 *   exchange, so no journal) and the
 *   defective goods leave quarantine
 *   (`rma_disposal`, the supplier keeps
 *   them).
 * - Credited: the defective goods leave
 *   quarantine (`rma_disposal`) + a
 *   supplier credit note (`CRN-`) + one
 *   balanced journal (Dr payables / Cr
 *   inventory). The F7.4 resolver nets
 *   the payable off the credit note.
 * - Repaired: the goods come back to
 *   the sellable warehouse
 *   (`transfer_out` + `transfer_in`).
 *   No journal.
 * - Rejected: the staff picks a
 *   disposition — `write_off` or
 *   `return_to_customer` (the goods
 *   leave quarantine + journal Dr
 *   `inventory_adjustment` / Cr inventory)
 *   or `sell_as_is` (transfer back to
 *   sellable, no journal).
 *
 * @param  array{outcome: string, disposition?: string|null}  $data
 */
final class ResolveSupplierRmaAction extends Action
{
    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var SupplierRma $rma */
        /** @var array $data */
        /** @var User $actor */
        [$business, $rma, $data, $actor] = $args;

        $businessId = (int) $business->getKey();
        $outcome = (string) $data['outcome'];

        if (! $rma->isSent()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.rma_not_sent'),
            ]);
        }

        if (! in_array($outcome, SupplierRma::OUTCOMES, true)) {
            throw ValidationException::withMessages([
                'outcome' => trans('purchasing.rma_outcome_unknown'),
            ]);
        }

        $disposition = $data['disposition'] ?? null;

        if ($outcome === SupplierRma::STATUS_REJECTED
            && ! in_array($disposition, SupplierRma::REJECTED_DISPOSITIONS, true)
        ) {
            throw ValidationException::withMessages([
                'disposition' => trans('purchasing.rma_disposition_required'),
            ]);
        }

        return DeadlockRetry::run(function () use ($business, $rma, $outcome, $disposition, $actor, $businessId): SupplierRma {
            return DB::transaction(function () use ($business, $rma, $outcome, $disposition, $actor, $businessId): SupplierRma {
                StockBalanceLocker::lockKeys($business, $rma->lines->map(fn ($line) => [
                    (int) $rma->warehouse_id,
                    (int) $line->product_id,
                    $line->variant_id !== null ? (int) $line->variant_id : null,
                ])->all());

                $quarantineId = (int) $rma->quarantine_warehouse_id;

                if ($outcome === SupplierRma::STATUS_REPLACED) {
                    foreach ($rma->lines as $line) {
                        $this->dispose($business, $rma, $line, $actor, $quarantineId);
                        $this->receiveReplacement($business, $rma, $line, $actor);
                    }
                } elseif ($outcome === SupplierRma::STATUS_CREDITED) {
                    $creditAmount = $rma->totalAmount();

                    foreach ($rma->lines as $line) {
                        $this->dispose($business, $rma, $line, $actor, $quarantineId);
                    }

                    $this->postCredit($business, $rma, $actor, $creditAmount);
                } elseif ($outcome === SupplierRma::STATUS_REPAIRED) {
                    foreach ($rma->lines as $line) {
                        $this->move($business, $rma, $line, $actor, $quarantineId, StockMovement::TYPE_TRANSFER_OUT, '-'.(string) $line->base_quantity);
                        $this->move($business, $rma, $line, $actor, (int) $rma->warehouse_id, StockMovement::TYPE_TRANSFER_IN, (string) $line->base_quantity);
                    }
                } else {
                    if ($disposition === SupplierRma::DISPOSITION_SELL_AS_IS) {
                        foreach ($rma->lines as $line) {
                            $this->move($business, $rma, $line, $actor, $quarantineId, StockMovement::TYPE_TRANSFER_OUT, '-'.(string) $line->base_quantity);
                            $this->move($business, $rma, $line, $actor, (int) $rma->warehouse_id, StockMovement::TYPE_TRANSFER_IN, (string) $line->base_quantity);
                        }
                    } else {
                        $writeOffAmount = $rma->totalAmount();

                        foreach ($rma->lines as $line) {
                            $this->dispose($business, $rma, $line, $actor, $quarantineId);
                        }

                        $this->postWriteOff($business, $rma, $actor, $writeOffAmount);
                    }
                }

                $rma->update([
                    'status' => $outcome,
                    'rejected_disposition' => $outcome === SupplierRma::STATUS_REJECTED ? $disposition : null,
                    'resolved_at' => CarbonImmutable::now(),
                ]);

                AuditLogger::record('purchasing.rma_resolved', $rma, [
                    'document_number' => $rma->document_number,
                    'outcome' => $outcome,
                    'disposition' => $disposition,
                ], $actor, $businessId);

                return $rma->fresh();
            });
        });
    }

    /** The defective goods leave quarantine — the supplier keeps them. */
    private function dispose(Business $business, SupplierRma $rma, SupplierRmaLine $line, User $actor, int $quarantineId): void
    {
        $this->move($business, $rma, $line, $actor, $quarantineId, StockMovement::TYPE_RMA_DISPOSAL, '-'.(string) $line->base_quantity);
    }

    /** The replacement stocks in at the original cost. */
    private function receiveReplacement(Business $business, SupplierRma $rma, SupplierRmaLine $line, User $actor): void
    {
        $this->move($business, $rma, $line, $actor, (int) $rma->warehouse_id, StockMovement::TYPE_PURCHASE_RECEIPT, (string) $line->base_quantity);
    }

    private function move(Business $business, SupplierRma $rma, SupplierRmaLine $line, User $actor, int $warehouseId, string $type, string $signedBaseQuantity): void
    {
        app(RecordStockMovementAction::class)($business, [
            'warehouse_id' => $warehouseId,
            'product_id' => $line->product_id,
            'variant_id' => $line->variant_id,
            'movement_type' => $type,
            'source_type' => 'supplier_rma',
            'source_id' => $rma->getKey(),
            'source_number' => $rma->document_number,
            'unit_id' => $line->unit_id,
            'unit_quantity' => $signedBaseQuantity,
            'conversion_factor' => (string) $line->conversion_factor_snapshot,
            'unit_cost' => (string) $line->cost_snapshot,
        ], $actor);
    }

    /** The credit note + the journal (Dr payables / Cr inventory). */
    private function postCredit(Business $business, SupplierRma $rma, User $actor, string $amount): void
    {
        $invoice = $rma->lines->first()?->invoiceLine?->invoice;

        $credit = SupplierCredit::create([
            'business_id' => $business->getKey(),
            'supplier_id' => $rma->supplier_id,
            'purchase_invoice_id' => $invoice !== null ? $invoice->getKey() : null,
            'supplier_rma_id' => $rma->getKey(),
            'document_number' => app(DocumentNumberService::class)->next((int) $business->getKey(), null, 'supplier_credit', 'CRN-', 4),
            'amount' => $amount,
            'currency' => $invoice !== null ? $invoice->currency : $business->base_currency,
            'posted_at' => CarbonImmutable::now(),
            'created_by' => $actor->getKey(),
        ]);

        $inventory = AccountMappingResolver::accountFor($business, 'inventory');
        $payables = AccountMappingResolver::accountFor($business, 'payables');

        app(PostingService::class)->post(
            $business,
            'supplier_rma_credit',
            (int) $rma->getKey(),
            $credit->document_number,
            $credit->currency,
            '1.0000',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => $payables->getKey(), 'debit' => $amount, 'credit' => '0.0000', 'party_type' => 'supplier', 'party_id' => $rma->supplier_id],
                ['gl_account_id' => $inventory->getKey(), 'debit' => '0.0000', 'credit' => $amount],
            ],
            null,
            $actor,
        );
    }

    /** The write-off journal (Dr inventory_adjustment / Cr inventory). */
    private function postWriteOff(Business $business, SupplierRma $rma, User $actor, string $amount): void
    {
        $inventory = AccountMappingResolver::accountFor($business, 'inventory');
        $adjustment = AccountMappingResolver::accountFor($business, 'inventory_adjustment');

        app(PostingService::class)->post(
            $business,
            'supplier_rma_write_off',
            (int) $rma->getKey(),
            $rma->document_number,
            $business->base_currency,
            '1.0000',
            CarbonImmutable::now(),
            [
                ['gl_account_id' => $adjustment->getKey(), 'debit' => $amount, 'credit' => '0.0000'],
                ['gl_account_id' => $inventory->getKey(), 'debit' => '0.0000', 'credit' => $amount],
            ],
            null,
            $actor,
        );
    }
}
