<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Purchasing\Models\PurchaseInvoice;
use App\Modules\Purchasing\Models\PurchaseReturn;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Estimate labelling (F11.6): wherever a figure is computed from
 * POSTED journals only, an unposted draft dated inside the viewed
 * period makes that figure an estimate — it will change once the
 * draft posts (or is cancelled). This service counts those drafts;
 * it never changes a figure and writes nothing.
 *
 * A draft's document date is its creation date in the business
 * timezone (drafts carry no posted date — `posted_at` is set only
 * at posting, and the journal then lands on the posting day).
 * The bounds use the Cairo-day UTC ranges (the F10.3 pattern:
 * never `whereDate` on a UTC timestamp).
 *
 * Purchase returns carry no branch of their own, so under a branch
 * filter they are counted through their linked purchase invoice;
 * an unlinked return has no attributable branch and is skipped
 * under a branch filter (it is still counted unfiltered).
 */
final class EstimateService
{
    public function __construct(
        private readonly DayCloseService $dayClose,
    ) {}

    /**
     * @return array{total: int, by_type: array{sales_invoice: int, purchase_invoice: int, sales_return: int, purchase_return: int}}
     */
    public function draftsInPeriod(Business $business, string $from, string $to, ?int $branchId = null): array
    {
        [$start] = $this->dayClose->dayBounds($business, $from);
        [, $end] = $this->dayClose->dayBounds($business, $to);

        $byType = [
            'sales_invoice' => $this->countDrafts(SalesInvoice::class, $business, $start, $end, $branchId),
            'purchase_invoice' => $this->countDrafts(PurchaseInvoice::class, $business, $start, $end, $branchId),
            'sales_return' => $this->countDrafts(SalesReturn::class, $business, $start, $end, $branchId),
            'purchase_return' => $this->countPurchaseReturnDrafts($business, $start, $end, $branchId),
        ];

        return ['total' => array_sum($byType), 'by_type' => $byType];
    }

    /**
     * @param  class-string<Model>  $model
     */
    private function countDrafts(
        string $model,
        Business $business,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $branchId,
    ): int {
        $query = $model::query()
            ->where('business_id', $business->getKey())
            ->where('status', 'draft')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        return (int) $query->count();
    }

    private function countPurchaseReturnDrafts(
        Business $business,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $branchId,
    ): int {
        $query = PurchaseReturn::query()
            ->where('business_id', $business->getKey())
            ->where('status', 'draft')
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end);

        if ($branchId !== null) {
            // No branch of its own: attribute through the linked
            // purchase invoice; an unlinked return is skipped.
            $query->whereHas('invoice', fn ($q) => $q->where('branch_id', $branchId));
        }

        return (int) $query->count();
    }
}
