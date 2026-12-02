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
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Support\StockBalanceLocker;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Shared\Audit\AuditLogger;
use App\Shared\Concurrency\DeadlockRetry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts a draft purchase return (F7.5):
 * the goods leave the warehouse (or move
 * to the quarantine warehouse) and the
 * payable falls by the return's total.
 * One balanced journal: Dr payables /
 * Cr inventory / Cr VAT input (the tax
 * leg only when positive). The posting
 * runs under the F6.9 deadlock retry
 * (ADR-006 purchase order: the supplier
 * row, then the stock balances ascending).
 * Re-posting refuses (the status guard is
 * the idempotency).
 */
final class PostPurchaseReturnAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var PurchaseReturn $purchaseReturn */
        /** @var User $actor */
        [$business, $purchaseReturn, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $purchaseReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('purchasing.return_foreign'),
            ]);
        }

        if (! $purchaseReturn->isDraft()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.return_not_draft'),
            ]);
        }

        $lines = $purchaseReturn->lines()->with('product')->get();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages([
                'lines' => trans('purchasing.lines_empty'),
            ]);
        }

        $inventoryValue = BigDecimal::zero();
        $taxValue = BigDecimal::zero();

        foreach ($lines as $line) {
            $inventoryValue = $inventoryValue->plus(
                BigDecimal::of($line->line_total)->minus(BigDecimal::of($line->tax_amount)),
            );
            $taxValue = $taxValue->plus(BigDecimal::of($line->tax_amount));
        }

        $total = BigDecimal::of($purchaseReturn->total_amount);

        return DeadlockRetry::run(function () use ($business, $purchaseReturn, $actor, $businessId, $lines, $inventoryValue, $taxValue, $total): PurchaseReturn {
            return DB::transaction(function () use ($business, $purchaseReturn, $actor, $businessId, $lines, $inventoryValue, $taxValue, $total): PurchaseReturn {
                $purchaseReturn->supplier()->lockForUpdate()->first();

                $keys = [];

                foreach ($lines as $line) {
                    $keys[] = [
                        (int) $purchaseReturn->warehouse_id,
                        (int) $line->product_id,
                        $line->variant_id !== null ? (int) $line->variant_id : null,
                    ];

                    if ($purchaseReturn->disposition === PurchaseReturn::DISPOSITION_QUARANTINE) {
                        $keys[] = [
                            (int) $purchaseReturn->quarantine_warehouse_id,
                            (int) $line->product_id,
                            $line->variant_id !== null ? (int) $line->variant_id : null,
                        ];
                    }
                }

                StockBalanceLocker::lockKeys($business, $keys);

                $inventoryAccount = AccountMappingResolver::accountFor($business, 'inventory');
                $vatAccount = AccountMappingResolver::accountFor($business, 'vat_input');
                $payablesAccount = AccountMappingResolver::accountFor($business, 'payables');

                foreach (['inventory' => $inventoryAccount, 'vat_input' => $vatAccount, 'payables' => $payablesAccount] as $role => $account) {
                    if ($account === null) {
                        throw ValidationException::withMessages([
                            'return' => trans('purchasing.post_unmapped_role', ['role' => $role]),
                        ]);
                    }
                }

                $movementWriter = app(RecordStockMovementAction::class);

                foreach ($lines as $line) {
                    // A negative quantity: the goods
                    // leave the warehouse.
                    $movementWriter($business, [
                        'warehouse_id' => (int) $purchaseReturn->warehouse_id,
                        'product_id' => (int) $line->product_id,
                        'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                        'movement_type' => StockMovement::TYPE_PURCHASE_RETURN,
                        'source_type' => 'purchase_return',
                        'source_id' => (int) $purchaseReturn->getKey(),
                        'source_number' => $purchaseReturn->document_number,
                        'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                        'unit_quantity' => '-'.$line->unit_quantity,
                        'conversion_factor' => (string) $line->conversion_factor_snapshot,
                        'unit_cost' => (string) $line->cost_snapshot,
                    ], $actor);

                    if ($purchaseReturn->disposition === PurchaseReturn::DISPOSITION_QUARANTINE) {
                        $movementWriter($business, [
                            'warehouse_id' => (int) $purchaseReturn->quarantine_warehouse_id,
                            'product_id' => (int) $line->product_id,
                            'variant_id' => $line->variant_id !== null ? (int) $line->variant_id : null,
                            'movement_type' => StockMovement::TYPE_TRANSFER_IN,
                            'source_type' => 'purchase_return',
                            'source_id' => (int) $purchaseReturn->getKey(),
                            'source_number' => $purchaseReturn->document_number,
                            'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
                            'unit_quantity' => (string) $line->unit_quantity,
                            'conversion_factor' => (string) $line->conversion_factor_snapshot,
                            'unit_cost' => (string) $line->cost_snapshot,
                        ], $actor);
                    }
                }

                $journalLines = [
                    [
                        'gl_account_id' => (int) $payablesAccount->getKey(),
                        'debit' => $total->toScale(4)->__toString(),
                        'credit' => '0.0000',
                    ],
                    [
                        'gl_account_id' => (int) $inventoryAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $inventoryValue->toScale(4, RoundingMode::HalfUp)->__toString(),
                    ],
                ];

                if ($taxValue->isPositive()) {
                    $journalLines[] = [
                        'gl_account_id' => (int) $vatAccount->getKey(),
                        'debit' => '0.0000',
                        'credit' => $taxValue->toScale(2)->__toString(),
                    ];
                }

                app(PostingService::class)->post(
                    $business,
                    'purchase_return',
                    (int) $purchaseReturn->getKey(),
                    $purchaseReturn->document_number,
                    $business->base_currency,
                    '1.0000',
                    CarbonImmutable::now(),
                    $journalLines,
                    $purchaseReturn->invoice !== null && $purchaseReturn->invoice->branch_id !== null ? (int) $purchaseReturn->invoice->branch_id : null,
                    $actor,
                );

                $purchaseReturn->update([
                    'status' => PurchaseReturn::STATUS_POSTED,
                ]);

                AuditLogger::record('purchasing.return_posted', $purchaseReturn, [
                    'document_number' => $purchaseReturn->document_number,
                ], $actor, $businessId);

                return $purchaseReturn->fresh();
            });
        });
    }
}
