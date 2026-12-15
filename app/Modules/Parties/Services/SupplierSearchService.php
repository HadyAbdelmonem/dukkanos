<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Supplier;

/**
 * The purchasing lists' supplier picker, served instead of shipped.
 *
 * Every purchasing list carried the shop's whole supplier book in its
 * props to fill one dropdown: 5,000 suppliers was 203 KB of a 414 KB
 * page, and 30,000 would be ~1.2 MB on each list. Same shape as
 * CustomerSearchService: the match is the one the dropdown did in the
 * browser — name, code or phone, anywhere in the value.
 */
final class SupplierSearchService
{
    /** How many rows the picker shows for one term. */
    public const LIMIT = 15;

    /**
     * @return list<array{id: int, name: string, code: string|null, phone: string|null}>
     */
    public function search(Business $business, string $query, int $limit = self::LIMIT): array
    {
        $term = trim($query);

        if ($term === '') {
            return [];
        }

        $like = '%'.$term.'%';

        $suppliers = Supplier::query()
            ->where('business_id', $business->getKey())
            ->where(function ($group) use ($like): void {
                $group->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'code', 'phone']);

        return $suppliers->map(fn (Supplier $supplier): array => $this->shape($supplier))->all();
    }

    /**
     * The one supplier a filter is already on, so the box can show its
     * name without the page carrying the book.
     *
     * @return list<array{id: int, name: string, code: string|null, phone: string|null}>
     */
    public function find(Business $business, mixed $supplierId): array
    {
        if (! is_numeric($supplierId)) {
            return [];
        }

        $supplier = Supplier::query()
            ->where('business_id', $business->getKey())
            ->whereKey((int) $supplierId)
            ->first(['id', 'name', 'code', 'phone']);

        return $supplier === null ? [] : [$this->shape($supplier)];
    }

    /**
     * @return array{id: int, name: string, code: string|null, phone: string|null}
     */
    private function shape(Supplier $supplier): array
    {
        return [
            'id' => (int) $supplier->getKey(),
            'name' => (string) $supplier->name,
            'code' => $supplier->code !== null ? (string) $supplier->code : null,
            'phone' => $supplier->phone !== null ? (string) $supplier->phone : null,
        ];
    }
}
