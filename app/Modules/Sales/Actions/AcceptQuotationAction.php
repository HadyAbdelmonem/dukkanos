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
 * Accepts a SENT quotation (F8.7): sent →
 * accepted. An expired offer cannot be
 * accepted — the customer accepted too
 * late, and the shop re-quotes.
 */
final class AcceptQuotationAction extends Action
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

        if ($quotation->valid_until !== null
            && $quotation->valid_until->isBefore(CarbonImmutable::today())
        ) {
            throw ValidationException::withMessages([
                'quotation' => trans('sales.quotation_expired'),
            ]);
        }

        $quotation->update([
            'status' => Quotation::STATUS_ACCEPTED,
            'accepted_at' => CarbonImmutable::now(),
        ]);

        AuditLogger::record('sales.quotation_accepted', $quotation, [
            'document_number' => $quotation->document_number,
            'total_amount' => (string) $quotation->total_amount,
        ], $actor, (int) $business->getKey());

        return $quotation->fresh();
    }
}
