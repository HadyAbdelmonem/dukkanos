<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Quotation;
use App\Shared\Audit\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Sends a DRAFT quotation (F8.7): draft →
 * sent. A draft whose validity has already
 * passed cannot be sent — the offer is
 * dead on arrival.
 */
final class SendQuotationAction extends Action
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

        if ($quotation->valid_until !== null
            && $quotation->valid_until->isBefore(CarbonImmutable::today())
        ) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_expired'),
            ]);
        }

        $quotation->update(['status' => Quotation::STATUS_SENT]);

        AuditLogger::record('sales.quotation_sent', $quotation, [
            'status' => ['old' => 'draft', 'new' => 'sent'], 'posted_by' => $quotation->posted_by,
            'document_number' => $quotation->document_number,
            'valid_until' => $quotation->valid_until !== null ? $quotation->valid_until->toDateString() : null,
        ], $actor, (int) $business->getKey());

        return $quotation->fresh();
    }
}
