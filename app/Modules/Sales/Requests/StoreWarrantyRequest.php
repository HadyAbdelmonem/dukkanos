<?php

declare(strict_types=1);

namespace App\Modules\Sales\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A warranty registration asks for the posted invoice line, the
 * serial/lot and the coverage dates/terms — never a customer or a
 * product: both come from the line itself (F8.15).
 */
final class StoreWarrantyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sales_invoice_line_id' => ['required', 'integer', 'exists:sales_invoice_lines,id'],
            'serial_number' => ['nullable', 'string', 'max:64'],
            'lot_number' => ['nullable', 'string', 'max:64'],
            'coverage_start_date' => ['nullable', 'date'],
            'coverage_end_date' => ['nullable', 'date'],
            'terms' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
