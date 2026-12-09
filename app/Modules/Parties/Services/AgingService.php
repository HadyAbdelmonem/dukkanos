<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentAllocation;
use App\Modules\Payments\Support\AllocatableDocumentRegistry;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Builds the aging for a party (F5.9,
 * E5.12): one row per document — the
 * opening balance is one "document", due
 * at creation — with its outstanding and
 * its bucket: current (not yet due), 1–30,
 * 31–60, 61–90, 90+ days past due. The
 * buckets sum to the party's total
 * outstanding.
 */
final class AgingService
{
    /**
     * @param  string  $partyType  'customer' or 'supplier'.
     * @return array{party: array{id: int, name: string, code: string}, as_of: string, rows: list<array{type: string, number: string|null, due_at: string, total: string, outstanding: string, bucket: string}>, buckets: array{current: string, days_1_30: string, days_31_60: string, days_61_90: string, days_90_plus: string}, total_outstanding: string}
     */
    public function forParty(Business $business, string $partyType, int $partyId, CarbonImmutable $asOf): array
    {
        $party = $this->partyFor($business, $partyType, $partyId);

        $rows = [];
        $buckets = [
            'current' => BigDecimal::zero(),
            'days_1_30' => BigDecimal::zero(),
            'days_31_60' => BigDecimal::zero(),
            'days_61_90' => BigDecimal::zero(),
            'days_90_plus' => BigDecimal::zero(),
        ];

        // The opening balance is one document, due at creation.
        // Its outstanding is reduced by the party's unapplied
        // credit (the oldest debt is settled first): a receipt
        // with no allocation is credit against the opening
        // balance. The math still reconciles with the statement
        // (see the plan): aging total = opening + charges −
        // receipts, whatever is allocated where.
        $opening = BigDecimal::of($party->opening_balance)
            ->minus($this->unappliedCreditFor($business, $partyType, $partyId));

        if ($opening->isNegative()) {
            $opening = BigDecimal::zero();
        }

        if ($opening->isPositive()) {
            $bucket = $this->bucket($party->created_at->toDateString(), $asOf);

            $rows[] = [
                'type' => 'opening_balance',
                'number' => null,
                'due_at' => $party->created_at->toDateString(),
                'total' => (string) $opening->toScale(4),
                'outstanding' => (string) $opening->toScale(4),
                'bucket' => $bucket,
            ];

            $buckets[$bucket] = $buckets[$bucket]->plus($opening);
        }

        foreach (AllocatableDocumentRegistry::listForParty($business, $partyType, $partyId) as $document) {
            $resolved = AllocatableDocumentRegistry::resolve($business, $document['type'], $document['id']);

            if ($resolved === null) {
                continue;
            }

            $outstanding = BigDecimal::of($resolved['outstanding']);

            if (! $outstanding->isPositive()) {
                continue;
            }

            $dueAt = $document['due_at'] ?? $document['issued_at'];
            $bucket = $this->bucket($dueAt, $asOf);

            $rows[] = [
                'type' => 'document',
                'number' => $document['document_number'],
                'due_at' => $dueAt,
                'total' => $document['total'],
                'outstanding' => (string) $outstanding->toScale(4),
                'bucket' => $bucket,
            ];

            $buckets[$bucket] = $buckets[$bucket]->plus($outstanding);
        }

        $total = BigDecimal::zero();

        foreach ($buckets as $amount) {
            $total = $total->plus($amount);
        }

        return [
            'party' => ['id' => (int) $party->getKey(), 'name' => $party->name, 'code' => $party->code],
            'as_of' => $asOf->toDateString(),
            'rows' => $rows,
            'buckets' => array_map(fn (BigDecimal $amount): string => (string) $amount->toScale(4), $buckets),
            'total_outstanding' => (string) $total->toScale(4),
        ];
    }

    /**
     * Lists every party of a type with a non-zero outstanding and its buckets.
     *
     * @return list<array{party: array{id: int, name: string, code: string}, as_of: string, rows: list<array{type: string, number: string|null, due_at: string, total: string, outstanding: string, bucket: string}>, buckets: array{current: string, days_1_30: string, days_31_60: string, days_61_90: string, days_90_plus: string}, total_outstanding: string}>
     */
    public function forBusiness(Business $business, string $partyType, CarbonImmutable $asOf): array
    {
        $model = match ($partyType) {
            'customer' => Customer::class,
            'supplier' => Supplier::class,
            default => throw ValidationException::withMessages([
                'party_type' => trans('statements.party_type_unknown'),
            ]),
        };

        $parties = [];

        foreach ($model::query()->where('business_id', $business->getKey())->orderBy('name')->get() as $party) {
            $aging = $this->forParty($business, $partyType, (int) $party->getKey(), $asOf);

            if (BigDecimal::of($aging['total_outstanding'])->isZero()) {
                continue;
            }

            $parties[] = $aging;
        }

        return $parties;
    }

    /** The party's unapplied credit: posted payments minus their active allocations. */
    private function unappliedCreditFor(Business $business, string $partyType, int $partyId): BigDecimal
    {
        $type = $partyType === 'customer' ? Payment::TYPE_RECEIPT : Payment::TYPE_PAYMENT;

        $payments = Payment::query()
            ->where('business_id', $business->getKey())
            ->where('party_type', $partyType)
            ->where('party_id', $partyId)
            ->where('payment_type', $type)
            ->where('status', Payment::STATUS_POSTED)
            ->with('allocations')
            ->get();

        $unapplied = BigDecimal::zero();

        foreach ($payments as $payment) {
            // Sum with BigDecimal, not the collection's float sum:
            // money must never pass through a float.
            $allocated = BigDecimal::zero();

            foreach ($payment->allocations as $allocation) {
                if ($allocation->status === PaymentAllocation::STATUS_ACTIVE) {
                    $allocated = $allocated->plus(BigDecimal::of($allocation->allocated_amount));
                }
            }

            $unapplied = $unapplied->plus(
                BigDecimal::of($payment->total_amount)->minus($allocated),
            );
        }

        return $unapplied;
    }

    private function bucket(string $dueAt, CarbonImmutable $asOf): string
    {
        $due = CarbonImmutable::parse($dueAt)->startOfDay();
        $days = $due->diffInDays($asOf->startOfDay(), false);

        if ($days <= 0) {
            return 'current';
        }

        if ($days <= 30) {
            return 'days_1_30';
        }

        if ($days <= 60) {
            return 'days_31_60';
        }

        if ($days <= 90) {
            return 'days_61_90';
        }

        return 'days_90_plus';
    }

    private function partyFor(Business $business, string $partyType, int $partyId): Customer|Supplier
    {
        $model = match ($partyType) {
            'customer' => Customer::query()->where('business_id', $business->getKey())->find($partyId),
            'supplier' => Supplier::query()->where('business_id', $business->getKey())->find($partyId),
            default => throw ValidationException::withMessages([
                'party_type' => trans('statements.party_type_unknown'),
            ]),
        };

        if ($model === null) {
            throw ValidationException::withMessages([
                'party_id' => trans('statements.party_not_found'),
            ]);
        }

        return $model;
    }
}
