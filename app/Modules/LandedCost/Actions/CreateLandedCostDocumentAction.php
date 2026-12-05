<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\LandedCost\Models\LandedCostComponent;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\LandedCost\Models\LandedCostDocumentReceipt;
use App\Modules\Purchasing\Models\PurchaseReceipt;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a landed-cost document as a draft (F14.5): the
 * components (freight, customs, clearing, insurance, other)
 * sum to the document total, and the linked receipts must be
 * posted purchase receipts of this business. Nothing posts
 * here — posting is PostLandedCostDocumentAction.
 */
final class CreateLandedCostDocumentAction extends Action
{
    protected function handle(mixed ...$args): LandedCostDocument
    {
        /** @var Business $business */
        /** @var array{supplier_id: int, allocation_method: string, notes?: string|null, components: list<array{component_type: string, amount: string, description?: string|null}>, receipt_ids: list<int>} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $total = BigDecimal::zero();
        foreach ($data['components'] as $component) {
            $amount = BigDecimal::of((string) $component['amount']);
            if ($amount->isNegative()) {
                throw ValidationException::withMessages([
                    'components' => trans('landed_cost.component_not_negative'),
                ]);
            }
            $total = $total->plus($amount);
        }

        if (! $total->isPositive()) {
            throw ValidationException::withMessages([
                'components' => trans('landed_cost.total_not_positive'),
            ]);
        }

        return DB::transaction(function () use ($business, $data, $actor, $total): LandedCostDocument {
            $receipts = PurchaseReceipt::query()
                ->where('business_id', $business->getKey())
                ->where('status', PurchaseReceipt::STATUS_POSTED)
                ->whereIn('id', $data['receipt_ids'])
                ->get();

            if ($receipts->count() !== count($data['receipt_ids'])) {
                throw ValidationException::withMessages([
                    'receipt_ids' => trans('landed_cost.receipt_not_posted'),
                ]);
            }

            $document = LandedCostDocument::create([
                'business_id' => $business->getKey(),
                'supplier_id' => $data['supplier_id'],
                'document_number' => app(DocumentNumberService::class)->next(
                    (int) $business->getKey(), null, 'landed_cost', 'LC-', 4,
                ),
                'allocation_method' => $data['allocation_method'],
                'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
                'status' => LandedCostDocument::STATUS_DRAFT,
                'created_by' => $actor->getKey(),
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($data['components'] as $component) {
                LandedCostComponent::create([
                    'landed_cost_document_id' => $document->getKey(),
                    'component_type' => $component['component_type'],
                    'amount' => (string) BigDecimal::of((string) $component['amount'])->toScale(4, RoundingMode::HalfUp),
                    'description' => $component['description'] ?? null,
                ]);
            }

            foreach ($receipts as $receipt) {
                LandedCostDocumentReceipt::create([
                    'landed_cost_document_id' => $document->getKey(),
                    'purchase_receipt_id' => $receipt->getKey(),
                ]);
            }

            AuditLogger::record('landed_cost.created', $document, [
                'document_number' => $document->document_number,
                'total_amount' => (string) $total->toScale(4, RoundingMode::HalfUp),
                'allocation_method' => $data['allocation_method'],
            ], $actor, (int) $business->getKey());

            return $document->fresh();
        });
    }
}
