<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Sales\Models\SalesReturn;

/**
 * Resolves a supplier RMA's
 * `customer_return_reference` to the
 * sales return it names (F8.9, the F7.7
 * FK): a POSTED sales return of this
 * business whose document number matches
 * the reference. Best-effort — a manual
 * or pre-system reference that matches
 * nothing resolves to null and the
 * string reference stays as-is.
 */
final class SalesReturnReferenceResolver
{
    public function resolveId(Business $business, ?string $reference): ?int
    {
        if ($reference === null || trim($reference) === '') {
            return null;
        }

        $salesReturn = SalesReturn::query()
            ->where('business_id', $business->getKey())
            ->where('document_number', trim($reference))
            ->where('status', SalesReturn::STATUS_POSTED)
            ->first(['id']);

        return $salesReturn !== null ? (int) $salesReturn->getKey() : null;
    }
}
