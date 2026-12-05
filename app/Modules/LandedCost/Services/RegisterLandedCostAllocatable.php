<?php

declare(strict_types=1);

namespace App\Modules\LandedCost\Services;

use App\Modules\Business\Models\Business;
use App\Modules\LandedCost\Models\LandedCostDocument;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Registers the `landed_cost` allocatable document (F14.5):
 * the F5.6 payment engine allocates supplier payments against
 * posted landed-cost documents, and the F5.9 statement + aging
 * list them for a supplier. Only POSTED documents are
 * allocatable — a draft has no payable yet. A landed-cost
 * document has no due date, so `due_at` is null (due on its
 * issue date per the registry contract). The document is base
 * currency only, so the total is the payable as-is.
 */
final class RegisterLandedCostAllocatable
{
    public function register(): void
    {
        AllocatableDocumentRegistry::register('landed_cost', function (Business $business, string|int $id): ?array {
            $document = LandedCostDocument::query()
                ->where('business_id', $business->getKey())
                ->where('status', LandedCostDocument::STATUS_POSTED)
                ->find($id);

            if ($document === null) {
                return null;
            }

            return [
                'total' => (string) BigDecimal::of((string) $document->total_amount)->toScale(4, RoundingMode::HalfUp),
                'currency' => $business->base_currency,
                'party_id' => (int) $document->supplier_id,
                'party_type' => 'supplier',
                'document_number' => $document->document_number,
                'issued_at' => $document->posted_at !== null ? $document->posted_at->toDateString() : $document->created_at->toDateString(),
                'due_at' => null,
            ];
        });

        AllocatableDocumentRegistry::registerLister('landed_cost', function (Business $business, string $partyType, int $partyId): array {
            if ($partyType !== 'supplier') {
                return [];
            }

            return LandedCostDocument::query()
                ->where('business_id', $business->getKey())
                ->where('supplier_id', $partyId)
                ->where('status', LandedCostDocument::STATUS_POSTED)
                ->orderBy('posted_at')
                ->orderBy('id')
                ->get()
                ->map(fn (LandedCostDocument $document): array => [
                    'type' => 'landed_cost',
                    'id' => $document->getKey(),
                    'document_number' => $document->document_number,
                    'total' => (string) BigDecimal::of((string) $document->total_amount)->toScale(4, RoundingMode::HalfUp),
                    'currency' => $business->base_currency,
                    'issued_at' => $document->posted_at !== null ? $document->posted_at->toDateString() : $document->created_at->toDateString(),
                    'due_at' => null,
                ])
                ->all();
        });
    }
}
