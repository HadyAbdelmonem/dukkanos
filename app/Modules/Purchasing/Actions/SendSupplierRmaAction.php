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
 * Send a logged RMA to the supplier
 * (F7.7): logged → sent. No stock
 * effect — the goods stay in the
 * quarantine warehouse in the books
 * until the outcome.
 */
final class SendSupplierRmaAction extends Action
{
    protected function handle(mixed ...$args): SupplierRma
    {
        /** @var Business $business */
        /** @var SupplierRma $rma */
        /** @var User $actor */
        [$business, $rma, $actor] = $args;

        if (! $rma->isLogged()) {
            throw ValidationException::withMessages([
                'status' => trans('purchasing.rma_not_logged'),
            ]);
        }

        return DB::transaction(function () use ($business, $rma, $actor): SupplierRma {
            $rma->update([
                'status' => SupplierRma::STATUS_SENT,
                'sent_at' => CarbonImmutable::now(),
            ]);

            AuditLogger::record('purchasing.rma_sent', $rma, [
                'document_number' => $rma->document_number,
            ], $actor, (int) $business->getKey());

            return $rma->fresh();
        });
    }
}
