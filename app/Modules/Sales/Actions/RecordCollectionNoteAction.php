<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Sales\Models\CollectionNote;
use App\Modules\Sales\Models\SalesInvoice;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Records a collection note / call-log entry (F9.6, E9.9). A note
 * never moves money, and a note with outcome `promised` does not
 * create a promise on its own — the promise is a separate record,
 * created explicitly.
 *
 * @param array{
 *   customer_id: int,
 *   sales_invoice_id?: int|null,
 *   type: string,
 *   note: string,
 *   outcome: string
 * } $data
 */
final class RecordCollectionNoteAction extends Action
{
    protected function handle(mixed ...$args): CollectionNote
    {
        /** @var Business $business */
        /** @var array{customer_id: int, sales_invoice_id?: int|null, type: string, note: string, outcome: string} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->where('id', (int) $data['customer_id'])
            ->first();

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('collections.customer_not_found'),
            ]);
        }

        $invoice = null;

        if (($data['sales_invoice_id'] ?? null) !== null) {
            $invoice = SalesInvoice::query()
                ->where('business_id', $businessId)
                ->where('customer_id', $customer->getKey())
                ->where('id', (int) $data['sales_invoice_id'])
                ->first();

            if ($invoice === null) {
                throw ValidationException::withMessages([
                    'sales_invoice_id' => trans('collections.invoice_not_found'),
                ]);
            }
        }

        if (! in_array((string) $data['type'], CollectionNote::TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => trans('collections.note_type_invalid'),
            ]);
        }

        if (! in_array((string) $data['outcome'], CollectionNote::OUTCOMES, true)) {
            throw ValidationException::withMessages([
                'outcome' => trans('collections.note_outcome_invalid'),
            ]);
        }

        $note = CollectionNote::query()->create([
            'business_id' => $businessId,
            'customer_id' => $customer->getKey(),
            'sales_invoice_id' => $invoice?->getKey(),
            'type' => $data['type'],
            'note' => trim((string) $data['note']),
            'outcome' => $data['outcome'],
            'created_by' => $actor->getKey(),
        ]);

        AuditLogger::record('collections.note_created', $note, [
            'customer_id' => $customer->getKey(),
            'type' => $note->type,
            'outcome' => $note->outcome,
        ], $actor, $businessId);

        return $note;
    }
}
