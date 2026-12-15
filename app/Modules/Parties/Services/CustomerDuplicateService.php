<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Support\EgyptianPhone;
use App\Shared\Arabic\ArabicNormalizer;
use Illuminate\Support\Collection;

/**
 * Duplicate-customer detection (F12.8). Active customers only, same
 * business. A pair matches on the same NORMALIZED phone (so 010… and
 * +20… are the same number) OR the same NORMALIZED name (so hamza /
 * alef / diacritic variants are the same name). Pairs are deduplicated
 * ((a,b) with a<b by id) and carry the reason, strongest first.
 */
final class CustomerDuplicateService
{
    /**
     * @return list<array{a: Customer, b: Customer, reason: string}>
     */
    public function pairs(Business $business): array
    {
        $businessId = (int) $business->getKey();

        /** @var Collection<int, Customer> $customers */
        $customers = Customer::query()
            ->where('business_id', $businessId)
            ->where('status', Customer::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        $byPhone = [];
        $byName = [];

        foreach ($customers as $customer) {
            if ($customer->phone !== null && $customer->phone !== '') {
                $byPhone[EgyptianPhone::normalize($customer->phone)][] = $customer;
            }

            $byName[ArabicNormalizer::normalize($customer->name)][] = $customer;
        }

        $pairs = [];
        $seen = [];

        $collect = function (array $groups, string $reason) use (&$pairs, &$seen): void {
            foreach ($groups as $group) {
                if (count($group) < 2) {
                    continue;
                }

                $count = count($group);
                for ($i = 0; $i < $count; $i++) {
                    for ($j = $i + 1; $j < $count; $j++) {
                        $key = $group[$i]->getKey().'-'.$group[$j]->getKey();
                        if (isset($seen[$key])) {
                            continue;
                        }
                        $seen[$key] = $reason;
                        $pairs[] = ['a' => $group[$i], 'b' => $group[$j], 'reason' => $reason];
                    }
                }
            }
        };

        // Phone matches first: they are the stronger signal.
        $collect($byPhone, 'phone');
        $collect($byName, 'name');

        return $pairs;
    }
}
