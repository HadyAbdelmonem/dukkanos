<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Quotation;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Rejects a SENT quotation (F8.7): sent →
 * rejected. This is also how a sent offer
 * is discarded — rejected quotations are
 * never deleted.
 */
final class RejectQuotationAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Quotation $quotation */
        /** @var User $actor */
        [$business, $quotation, $actor] = $args;

        if ((int) $quotation->business_id !== (int) $business->getKey()) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_foreign'),
            ]);
        }

        if (! $quotation->isSent()) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_not_sent'),
            ]);
        }

        $quotation->update(['status' => Quotation::STATUS_REJECTED]);

        AuditLogger::record('sales.quotation_rejected', $quotation, [
            'document_number' => $quotation->document_number,
        ], $actor, (int) $business->getKey());

        return $quotation->fresh();
    }
}
