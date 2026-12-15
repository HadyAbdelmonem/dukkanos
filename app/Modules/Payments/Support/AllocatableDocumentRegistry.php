<?php

declare(strict_types=1);

namespace App\Modules\Payments\Support;

use App\Modules\Business\Models\Business;
use App\Modules\Payments\Models\PaymentAllocation;
use Brick\Math\BigDecimal;

/**
 * The allocation seam (F5.6). Document types
 * register a resolver that returns the live
 * document snapshot — total, currency, party
 * and the amount already allocated by other
 * payments — or null when the document does
 * not exist (or belongs to another business).
 * No resolver is registered in production
 * yet: `sales_invoice` and `purchase_invoice`
 * register in F7/F8. An allocation against
 * an unknown type is refused by the action.
 *
 * The resolver shape:
 * `fn (Business $business, string|int $id): ?array{total: string, currency: string, party_id: int|null, party_type: string|null, document_number?: string, issued_at?: string, due_at?: string|null}`
 *
 * A resolver may also register a lister — a callable that returns
 * every document of its type for a party (F5.9's aging and
 * statements read through it; F7/F8 register the real ones).
 * A document without a due date is due on its issue date.
 */
final class AllocatableDocumentRegistry
{
    /** @var array<string, callable(Business, string|int): ?array{total: string, currency: string, party_id: int|null, party_type: string|null, document_number?: string, issued_at?: string, due_at?: string|null}> */
    private static array $resolvers = [];

    /** @var array<string, callable(Business, string, int): list<array{type: string, id: string|int, document_number: string, total: string, currency: string, issued_at: string, due_at: string|null}>> */
    private static array $listers = [];

    /** @param  callable(Business, string|int): ?array{total: string, currency: string, party_id: int|null, party_type: string|null, document_number?: string, issued_at?: string, due_at?: string|null}  $resolver */
    public static function register(string $type, callable $resolver): void
    {
        self::$resolvers[$type] = $resolver;
    }

    /** @param  callable(Business, string, int): list<array{type: string, id: string|int, document_number: string, total: string, currency: string, issued_at: string, due_at: string|null}>  $lister */
    public static function registerLister(string $type, callable $lister): void
    {
        self::$listers[$type] = $lister;
    }

    /**
     * Every document of every registered type for one party, in
     * issue-date order. With no listers registered the list is empty.
     *
     * @return list<array{type: string, id: string|int, document_number: string, total: string, currency: string, issued_at: string, due_at: string|null}>
     */
    public static function listForParty(Business $business, string $partyType, int $partyId): array
    {
        $documents = [];

        foreach (self::$listers as $type => $lister) {
            foreach ($lister($business, $partyType, $partyId) as $document) {
                $documents[] = $document;
            }
        }

        usort($documents, fn (array $a, array $b) => strcmp($a['issued_at'], $b['issued_at']));

        return $documents;
    }

    public static function forget(string $type): void
    {
        unset(self::$resolvers[$type], self::$listers[$type]);
    }

    public static function forgetAll(): void
    {
        self::$resolvers = [];
        self::$listers = [];
    }

    /** @return array{total: string, currency: string, party_id: int|null, party_type: string|null, allocated: string, outstanding: string, document_number?: string, issued_at?: string, due_at?: string|null}|null */
    public static function resolve(Business $business, string $type, string|int $id): ?array
    {
        $resolver = self::$resolvers[$type] ?? null;

        if ($resolver === null) {
            return null;
        }

        $document = $resolver($business, $id);

        if ($document === null) {
            return null;
        }

        $allocated = (string) PaymentAllocation::query()
            ->where('allocatable_type', $type)
            ->where('allocatable_id', (string) $id)
            ->where('status', PaymentAllocation::STATUS_ACTIVE)
            ->whereHas('payment', fn ($query) => $query->where('business_id', $business->getKey()))
            ->sum('allocated_amount');

        $outstanding = (string) BigDecimal::of($document['total'])->minus(BigDecimal::of($allocated))->toScale(4);

        return [...$document, 'allocated' => $allocated, 'outstanding' => $outstanding];
    }
}
