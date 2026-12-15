<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;

/**
 * The list screens' customer picker, served instead of shipped.
 *
 * Every sales list used to carry the shop's whole customer book in its
 * props to fill one filter dropdown: on a shop with 30,000 customers
 * that was 2.7 MB of the page and ~149 MB of memory, and the orders,
 * quotations and returns lists did not survive the request at all.
 *
 * The match is the same one the dropdown did in the browser: name,
 * code or phone, anywhere in the value.
 */
final class CustomerSearchService
{
    /** How many rows the picker shows for one term. */
    public const LIMIT = 15;

    /**
     * @return list<array{id: int, name: string, code: string, phone: string|null}>
     */
    public function search(Business $business, string $query, int $limit = self::LIMIT): array
    {
        $term = trim($query);

        if ($term === '') {
            return [];
        }

        $like = '%'.$term.'%';

        $customers = Customer::query()
            ->where('business_id', $business->getKey())
            ->where(function ($group) use ($like): void {
                $group->where('name', 'like', $like)
                    ->orWhere('code', 'like', $like)
                    ->orWhere('phone', 'like', $like);
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'code', 'phone']);

        return $customers->map(fn (Customer $customer): array => $this->shape($customer))->all();
    }

    /**
     * The one customer a filter is already on, so the box can show its
     * name without the page carrying the book.
     *
     * @return list<array{id: int, name: string, code: string, phone: string|null}>
     */
    public function find(Business $business, mixed $customerId): array
    {
        if (! is_numeric($customerId)) {
            return [];
        }

        $customer = Customer::query()
            ->where('business_id', $business->getKey())
            ->whereKey((int) $customerId)
            ->first(['id', 'name', 'code', 'phone']);

        return $customer === null ? [] : [$this->shape($customer)];
    }

    /**
     * @return array{id: int, name: string, code: string, phone: string|null}
     */
    private function shape(Customer $customer): array
    {
        return [
            'id' => (int) $customer->getKey(),
            'name' => (string) $customer->name,
            'code' => (string) $customer->code,
            'phone' => $customer->phone !== null ? (string) $customer->phone : null,
        ];
    }
}
