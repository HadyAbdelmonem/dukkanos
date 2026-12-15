<?php

declare(strict_types=1);

namespace App\Shared\LinkedRecords;

use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Builds the linked-records graph for one
 * record (F5.10, E5.18/E5.19): the record
 * itself plus its links, each
 * permission-checked by the record's own
 * resolver. An unknown type or a missing
 * record is refused with a clean
 * ValidationException (the controller
 * turns it into a 404).
 */
final class LinkedRecordsService
{
    /**
     * The tolerant variant for the show pages: a page's own
     * authorization differs from the graph's (a cashier may
     * view an account's show page but not its ledger), so a
     * refused graph is null — never a 500. The standalone
     * drill-down page uses forRecord() and 404s instead.
     *
     * @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>}|null
     */
    public function forRecordOrNull(Business $business, User $user, string $type, int|string $id): ?array
    {
        try {
            return $this->forRecord($business, $user, $type, $id);
        } catch (ValidationException) {
            return null;
        }
    }

    /** @return array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null, links: list<array{type: string, id: int|string, label: string, number: string|null, status: string, url: string|null, amount: string|null}>} */
    public function forRecord(Business $business, User $user, string $type, int|string $id): array
    {
        if (! LinkedRecordsRegistry::has($type)) {
            throw ValidationException::withMessages([
                'type' => trans('linked_records.type_unknown'),
            ]);
        }

        $node = LinkedRecordsRegistry::resolve($business, $user, $type, $id);

        if ($node === null) {
            throw ValidationException::withMessages([
                'id' => trans('linked_records.record_not_found'),
            ]);
        }

        return $node;
    }
}
