<?php

declare(strict_types=1);

namespace App\Modules\Sales\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Sales\Models\Warranty;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Updates a warranty card (F8.15). Only the correctable fields may
 * change — the terms, the coverage dates and the serial/lot. The
 * linkage (customer, invoice, line, product) is immutable: historic
 * warranty data is never silently overwritten, and every change is
 * written to the audit log with before/after values. A voided card
 * cannot be edited.
 *
 * @param  array{serial_number?: string|null, lot_number?: string|null, coverage_start_date?: string|null, coverage_end_date?: string|null, terms?: string|null}  $data
 */
final class UpdateWarrantyAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Business $business */
        /** @var Warranty $warranty */
        /** @var array{serial_number?: string|null, lot_number?: string|null, coverage_start_date?: string|null, coverage_end_date?: string|null, terms?: string|null} $data */
        /** @var User $actor */
        [$business, $warranty, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ((int) $warranty->business_id !== $businessId || $warranty->isVoided()) {
            throw ValidationException::withMessages([
                'warranty' => trans('warranty.cannot_update_voided'),
            ]);
        }

        $changes = [];

        if (array_key_exists('serial_number', $data)) {
            $serial = $data['serial_number'] !== null && trim((string) $data['serial_number']) !== ''
                ? trim((string) $data['serial_number'])
                : null;

            if ($serial !== $warranty->serial_number) {
                if ($serial !== null) {
                    $duplicate = Warranty::query()
                        ->where('business_id', $businessId)
                        ->where('product_id', (int) $warranty->product_id)
                        ->where('serial_number', $serial)
                        ->where('id', '!=', (int) $warranty->getKey())
                        ->exists();

                    if ($duplicate) {
                        throw ValidationException::withMessages([
                            'serial_number' => trans('warranty.serial_duplicate'),
                        ]);
                    }
                }

                $changes['serial_number'] = ['old' => $warranty->serial_number, 'new' => $serial];
            }
        }

        if (array_key_exists('lot_number', $data)) {
            $lot = $data['lot_number'] !== null && trim((string) $data['lot_number']) !== ''
                ? trim((string) $data['lot_number'])
                : null;

            if ($lot !== $warranty->lot_number) {
                $changes['lot_number'] = ['old' => $warranty->lot_number, 'new' => $lot];
            }
        }

        if (array_key_exists('coverage_start_date', $data) && $data['coverage_start_date'] !== null) {
            $start = $data['coverage_start_date'];

            if ($start !== $warranty->coverage_start_date->toDateString()) {
                $changes['coverage_start_date'] = ['old' => $warranty->coverage_start_date->toDateString(), 'new' => $start];
            }
        }

        if (array_key_exists('coverage_end_date', $data) && $data['coverage_end_date'] !== null) {
            $end = $data['coverage_end_date'];

            if ($end !== $warranty->coverage_end_date->toDateString()) {
                $changes['coverage_end_date'] = ['old' => $warranty->coverage_end_date->toDateString(), 'new' => $end];
            }
        }

        if (array_key_exists('terms', $data)) {
            $terms = $data['terms'] !== null && trim((string) $data['terms']) !== ''
                ? trim((string) $data['terms'])
                : null;

            if ($terms !== $warranty->terms) {
                $changes['terms'] = ['old' => $warranty->terms, 'new' => $terms];
            }
        }

        $newStart = $changes['coverage_start_date']['new'] ?? $warranty->coverage_start_date->toDateString();
        $newEnd = $changes['coverage_end_date']['new'] ?? $warranty->coverage_end_date->toDateString();

        if ($newEnd < $newStart) {
            throw ValidationException::withMessages([
                'coverage_end_date' => trans('warranty.end_before_start'),
            ]);
        }

        if ($changes === []) {
            return $warranty;
        }

        $updates = [];
        foreach ($changes as $field => $pair) {
            $updates[$field] = $pair['new'];
        }

        $warranty->update($updates);

        AuditLogger::record('warranty.updated', $warranty, $changes, $actor, $businessId);

        return $warranty->fresh();
    }
}
