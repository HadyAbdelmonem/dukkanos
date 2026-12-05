<?php

declare(strict_types=1);

namespace App\Modules\Installments\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Installments\Models\InstallmentRow;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Registers the `installment` allocatable document (F15.1):
 * the F5.6 payment engine allocates customer receipts against
 * individual installment rows, and the F5.9 statement lists
 * them for the customer. Only OPEN rows of ACTIVE plans are
 * allocatable — a paid/restructured/cancelled row has no
 * outstanding. The row's total is its amount + the assessed
 * fee − the waived fee (the paid amount is the Σ active
 * allocations, so the registry's outstanding is exact).
 * The row's currency is the plan invoice's currency.
 */
final class RegisterInstallmentAllocatable
{
    public function register(): void
    {
        AllocatableDocumentRegistry::register('installment', function (Business $business, string|int $id): ?array {
            $row = InstallmentRow::query()
                ->whereHas('plan', fn ($query) => $query
                    ->where('business_id', $business->getKey())
                    ->where('status', 'active'))
                ->whereIn('status', [
                    InstallmentRow::STATUS_PENDING,
                    InstallmentRow::STATUS_DUE,
                    InstallmentRow::STATUS_OVERDUE,
                    InstallmentRow::STATUS_PARTIAL,
                ])
                ->find($id);

            if ($row === null) {
                return null;
            }

            $plan = $row->plan;

            return [
                'total' => (string) BigDecimal::of((string) $row->amount)
                    ->plus($row->feeOutstanding())
                    ->toScale(4, RoundingMode::HalfUp),
                'currency' => (string) $plan->salesInvoice->currency,
                'party_id' => (int) $plan->customer_id,
                'party_type' => 'customer',
                'document_number' => $plan->salesInvoice->document_number.'-'.$row->number,
                'issued_at' => $plan->created_at->toDateString(),
                'due_at' => $row->due_date->toDateString(),
            ];
        });

        AllocatableDocumentRegistry::registerLister('installment', function (Business $business, string $partyType, int $partyId): array {
            if ($partyType !== 'customer') {
                return [];
            }

            return InstallmentRow::query()
                ->whereHas('plan', fn ($query) => $query
                    ->where('business_id', $business->getKey())
                    ->where('customer_id', $partyId)
                    ->where('status', 'active'))
                ->whereIn('status', [
                    InstallmentRow::STATUS_PENDING,
                    InstallmentRow::STATUS_DUE,
                    InstallmentRow::STATUS_OVERDUE,
                    InstallmentRow::STATUS_PARTIAL,
                ])
                ->orderBy('due_date')
                ->orderBy('id')
                ->get()
                ->map(fn (InstallmentRow $row): array => [
                    'type' => 'installment',
                    'id' => $row->getKey(),
                    'document_number' => $row->plan->salesInvoice->document_number.'-'.$row->number,
                    'total' => (string) BigDecimal::of((string) $row->amount)
                        ->plus($row->feeOutstanding())
                        ->toScale(4, RoundingMode::HalfUp),
                    'currency' => (string) $row->plan->salesInvoice->currency,
                    'issued_at' => $row->plan->created_at->toDateString(),
                    'due_at' => $row->due_date->toDateString(),
                ])
                ->all();
        });
    }
}
