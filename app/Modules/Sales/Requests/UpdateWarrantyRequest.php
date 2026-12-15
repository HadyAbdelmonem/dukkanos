<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A warranty correction accepts only the correctable fields — the
 * serial/lot, the coverage dates and the terms. The linkage
 * (customer, invoice, line, product) is immutable: any such field
 * in the payload is not validated here and is ignored by the
 * action (E8.19 — historic data is never silently overwritten).
 */
final class UpdateWarrantyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'serial_number' => ['nullable', 'string', 'max:64'],
            'lot_number' => ['nullable', 'string', 'max:64'],
            'coverage_start_date' => ['nullable', 'date'],
            'coverage_end_date' => ['nullable', 'date'],
            'terms' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
