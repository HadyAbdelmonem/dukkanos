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
 * Deletes a DRAFT quotation (F8.7). A
 * draft is un-sent and has no financial
 * effect — deleting it is discarding a
 * quote. Sent / accepted / expired /
 * rejected quotations are never deleted.
 */
final class DeleteQuotationAction extends Action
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

        if (! $quotation->isDraft()) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_not_draft'),
            ]);
        }

        $documentNumber = $quotation->document_number;

        $quotation->delete();

        AuditLogger::record('sales.quotation_deleted', $quotation, [
            'document_number' => $documentNumber,
        ], $actor, (int) $business->getKey());

        return true;
    }
}
