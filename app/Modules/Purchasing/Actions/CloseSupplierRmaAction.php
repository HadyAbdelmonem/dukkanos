<?php

declare(strict_types=1);

namespace App\Modules\Purchasing\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Purchasing\Models\SupplierRma;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Close an RMA (F7.7): any outcome →
 * closed. A closed RMA is terminal.
 * No stock or journal effect — the
 * outcome already did its work.
 */
final class CloseSupplierRmaAction extends Action
{
    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var SupplierRma $rma */
        /** @var User $actor */
        [$business, $rma, $actor] = $args;

        if (! $rma->isResolved()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.rma_not_resolved'),
            ]);
        }

        return DB::transaction(function () use ($business, $rma, $actor): SupplierRma {
            $rma->update([
                'status' => SupplierRma::STATUS_CLOSED,
                'closed_at' => CarbonImmutable::now(),
            ]);

            AuditLogger::record('purchasing.rma_closed', $rma, [
                'document_number' => $rma->document_number,
            ], $actor, (int) $business->getKey());

            return $rma->fresh();
        });
    }
}
