<?php

declare(strict_types=1);

namespace App\Modules\Consignment\Actions;

use App\Actions\Action;
use App\Modules\Accounting\Models\JournalEntry;
use App\Modules\Accounting\Services\PostingService;
use App\Modules\Accounting\Support\AccountMappingResolver;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Support\TaxCalculator;
use App\Modules\Identity\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseInvoiceLine;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Creates + posts the payable for a consignment sale
 * (F15.3 D3): a normal posted `purchase_invoice` from the
 * consignor for the consumed quantities at the agreed
 * cost — flagged `is_consignment` — with ONE journal:
 * Dr COGS / Cr Payables. NO stock movement and NO
 * inventory line: the stock was never ours, so there is
 * nothing to relieve. Because it is a normal posted
 * purchase invoice, the supplier sub-ledger, the
 * statement and the normal supplier payment flow all
 * see it (D6).
 */
final class PostConsignmentPurchaseAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Supplier $supplier */
        /** @var Warehouse $warehouse */
        /** @var list<array{product_id: int, variant_id: int|null, unit_id: int|null, base_quantity: string, agreed_unit_cost: string, consignment_receipt_line_id?: int|null}> $lines */
        /** @var User $actor */
        [$business, $supplier, $warehouse, $lines, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($lines === []) {
            throw ValidationException::withMessages([
                'lines' => trans('consignment.no_consumption'),
            ]);
        }

        $baseCurrency = $business->settings !== null && $business->settings->currency !== ''
            ? (string) $business->settings->currency
            : 'EGP';

        $cogsAccount = AccountMappingResolver::accountFor($business, 'cogs');
        $payablesAccount = AccountMappingResolver::accountFor($business, 'payables');

        foreach (['cogs' => $cogsAccount, 'payables' => $payablesAccount] as $role => $account) {
            if ($account === null) {
                throw ValidationException::withMessages([
                    'invoice' => trans('purchasing.post_unmapped_role', ['role' => $role]),
                ]);
            }
        }

        $total = BigDecimal::zero();
        $prepared = [];

        foreach ($lines as $line) {
            $amount = BigDecimal::of($line['base_quantity'])
                ->multipliedBy(BigDecimal::of($line['agreed_unit_cost']))
                ->toScale(4, RoundingMode::HalfUp);

            $total = $total->plus($amount);

            $prepared[] = [
                'product_id' => (int) $line['product_id'],
                'variant_id' => $line['variant_id'],
                'unit_id' => $line['unit_id'],
                'base_quantity' => (string) BigDecimal::of($line['base_quantity'])->toScale(3, RoundingMode::HalfUp),
                'agreed_unit_cost' => (string) BigDecimal::of($line['agreed_unit_cost'])->toScale(4, RoundingMode::HalfUp),
                'line_total' => (string) $amount->toScale(4, RoundingMode::HalfUp),
                'consignment_receipt_line_id' => $line['consignment_receipt_line_id'] ?? null,
            ];
        }

        $invoice = PurchaseInvoice::query()->create([
            'business_id' => $businessId,
            'branch_id' => (int) $warehouse->branch_id,
            'supplier_id' => (int) $supplier->getKey(),
            'warehouse_id' => (int) $warehouse->getKey(),
            'document_number' => app(DocumentNumberService::class)->next($businessId, null, 'purchase_invoice', 'PIN-', 4),
            'status' => PurchaseInvoice::STATUS_DRAFT,
            'is_consignment' => true,
            'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
            'currency' => $baseCurrency,
            'exchange_rate' => '1.00000000',
            'created_by' => (int) $actor->getKey(),
        ]);

        foreach ($prepared as $row) {
            PurchaseInvoiceLine::query()->create([
                'purchase_invoice_id' => (int) $invoice->getKey(),
                'consignment_receipt_line_id' => $row['consignment_receipt_line_id'] ?? null,
                'product_id' => $row['product_id'],
                'variant_id' => $row['variant_id'],
                'unit_id' => $row['unit_id'],
                'unit_quantity' => $row['base_quantity'],
                'conversion_factor_snapshot' => '1.00000000',
                'base_quantity' => $row['base_quantity'],
                'unit_cost' => $row['agreed_unit_cost'],
                'discount_amount' => '0.0000',
                'allocated_discount_amount' => '0.0000',
                'allocated_freight_amount' => '0.0000',
                'tax_amount' => '0.0000',
                'tax_class' => TaxCalculator::CLASS_EXEMPT,
                'line_total' => $row['line_total'],
                'cost_snapshot' => $row['agreed_unit_cost'],
            ]);
        }

        /** @var JournalEntry $journal */
        $journal = app(PostingService::class)->post(
            $business,
            'purchase_invoice',
            (int) $invoice->getKey(),
            $invoice->document_number,
            $baseCurrency,
            '1.00000000',
            CarbonImmutable::now(),
            [
                [
                    'gl_account_id' => (int) $cogsAccount->getKey(),
                    'debit' => (string) $total->toScale(4, RoundingMode::HalfUp),
                    'credit' => '0.0000',
                ],
                [
                    'gl_account_id' => (int) $payablesAccount->getKey(),
                    'debit' => '0.0000',
                    'credit' => (string) $total->toScale(4, RoundingMode::HalfUp),
                ],
            ],
            (int) $warehouse->branch_id,
            $actor,
        );

        $invoice->update([
            'status' => PurchaseInvoice::STATUS_POSTED,
            'posted_at' => CarbonImmutable::now(),
        ]);

        AuditLogger::record('purchasing.invoice_posted', $invoice, [
            'document_number' => $invoice->document_number,
            'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
            'journal_entry_id' => $journal->getKey(),
            'is_consignment' => true,
        ], $actor, $businessId);

        return $invoice->fresh();
    }
}
