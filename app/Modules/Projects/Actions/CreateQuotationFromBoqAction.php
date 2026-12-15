<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Support\TaxLineCalculator;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Sales\Models\Quotation;
use App\Modules\Sales\Services\SalesInvoiceLineResolver;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Builds a draft quotation from the BOQ (F15.2, D3): one
 * quotation line per BOQ line that has a product, priced at
 * the BOQ unit price — the contracted price, NOT the price
 * list (the pricing engine would re-price it). Tax per line
 * comes from TaxLineCalculator, the same calculator the
 * pricing engine uses. BOQ lines with no product are service
 * items: they cannot become quotation lines and are skipped;
 * a BOQ with no product line at all is refused. The floor /
 * below-cost policy is NOT enforced here — the BOQ price is
 * the agreed contract price, approved when the BOQ was
 * built (the accountant reviewer should confirm this rule).
 */
final class CreateQuotationFromBoqAction extends Action
{
    public function __construct(
        private readonly SalesInvoiceLineResolver $resolver,
        private readonly TaxLineCalculator $tax,
    ) {}

    protected function handle(mixed ...$args): Quotation
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var array{valid_until?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $project, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $project->isActive()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_not_active'),
            ]);
        }

        $boqLines = $project->boqLines()->whereNotNull('product_id')->get();

        if ($boqLines->isEmpty()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.boq_no_product_lines'),
            ]);
        }

        $lines = $boqLines->map(fn ($line): array => [
            'product_id' => (int) $line->product_id,
            'unit_id' => $line->unit_id !== null ? (int) $line->unit_id : null,
            'unit_quantity' => (string) $line->quantity,
        ])->all();

        $resolved = $this->resolver->resolve($business, $lines);

        $isTaxInclusive = (bool) ($business->settings->tax_inclusive ?? false);
        $currency = $business->settings !== null && $business->settings->currency !== ''
            ? (string) $business->settings->currency
            : 'EGP';

        $documentNumber = app(DocumentNumberService::class)->next(
            $businessId, null, 'quotation', 'QTN-', 4,
        );

        return DB::transaction(function () use ($business, $businessId, $project, $boqLines, $resolved, $isTaxInclusive, $currency, $documentNumber, $data, $actor): Quotation {
            $netTotal = BigDecimal::zero();
            $taxTotal = BigDecimal::zero();
            $computed = [];

            foreach ($resolved as $index => $line) {
                $boqLine = $boqLines[$index];
                $gross = BigDecimal::of((string) $boqLine->quantity)
                    ->multipliedBy(BigDecimal::of((string) $boqLine->unit_price))
                    ->toScale(4, RoundingMode::HalfUp);

                $breakdown = $this->tax->forLine(
                    $business,
                    $line['product'],
                    (string) $gross->toScale(2, RoundingMode::HalfUp),
                    $isTaxInclusive,
                    CarbonImmutable::today(),
                );

                $net = BigDecimal::of($breakdown['net']);
                $tax = BigDecimal::of($breakdown['tax']);

                $computed[] = [
                    'resolved' => $line,
                    'unit_price' => (string) BigDecimal::of((string) $boqLine->unit_price)->toScale(4, RoundingMode::HalfUp),
                    'net' => (string) $net->toScale(4, RoundingMode::HalfUp),
                    'tax' => (string) $tax->toScale(4, RoundingMode::HalfUp),
                    'line_total' => (string) $net->plus($tax)->toScale(4, RoundingMode::HalfUp),
                    'tax_class' => (string) $breakdown['tax_class'],
                ];

                $netTotal = $netTotal->plus($net);
                $taxTotal = $taxTotal->plus($tax);
            }

            $total = $netTotal->plus($taxTotal);

            $quotation = Quotation::create([
                'business_id' => $businessId,
                'branch_id' => null,
                'customer_id' => $project->customer_id,
                'project_id' => $project->getKey(),
                'document_number' => $documentNumber,
                'status' => Quotation::STATUS_DRAFT,
                'version' => 1,
                'valid_until' => $data['valid_until'] ?? null,
                'discount_amount' => '0.0000',
                'is_tax_inclusive' => $isTaxInclusive,
                'subtotal_amount' => (string) $netTotal->toScale(4, RoundingMode::HalfUp),
                'tax_amount' => (string) $taxTotal->toScale(4, RoundingMode::HalfUp),
                'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
                'currency' => $currency,
                'exchange_rate' => '1.000000',
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($computed as $line) {
                $quotation->lines()->create([
                    'product_id' => $line['resolved']['product']->getKey(),
                    'variant_id' => $line['resolved']['variant_id'],
                    'unit_id' => $line['resolved']['unit_id'],
                    'unit_quantity' => $line['resolved']['unit_quantity'],
                    'conversion_factor_snapshot' => $line['resolved']['conversion_factor'],
                    'base_quantity' => $line['resolved']['base_quantity'],
                    'unit_price' => $line['unit_price'],
                    'discount_percent' => '0.0000',
                    'discount_amount' => '0.0000',
                    'allocated_discount_amount' => '0.0000',
                    'tax_amount' => $line['tax'],
                    'line_total' => $line['line_total'],
                    'is_tax_inclusive' => $isTaxInclusive,
                ]);
            }

            AuditLogger::record('projects.quotation_from_boq', $quotation, [
                'project_id' => $project->getKey(),
                'document_number' => $documentNumber,
                'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
            ], $actor, $businessId);

            return $quotation;
        });
    }
}
