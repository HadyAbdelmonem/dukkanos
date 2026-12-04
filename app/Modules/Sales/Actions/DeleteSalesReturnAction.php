<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\SalesReturn;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes a DRAFT sales return (F8.9). A
 * draft holds no stock and posted no
 * journal, so deleting it is safe. A
 * posted return stands — correction is
 * F8.10's job, not deletion. A return
 * that already spawned an exchange sale
 * is not deleted either: the exchange
 * invoice points back at it.
 */
final class DeleteSalesReturnAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var SalesReturn $salesReturn */
        /** @var User $actor */
        [$business, $salesReturn, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $salesReturn->business_id !== $businessId) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_foreign'),
            ]);
        }

        if (! $salesReturn->isDraft()) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_not_deletable'),
            ]);
        }

        if ($salesReturn->exchange_invoice_id !== null) {
            throw ValidationException::withMessages([
                'return' => trans('sales.return_has_exchange'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $salesReturn, $actor): bool {
            AuditLogger::record('sales.return_deleted', $salesReturn, [
                'document_number' => $salesReturn->document_number,
            ], $actor, $businessId);

            return (bool) $salesReturn->delete();
        });
    }
}
