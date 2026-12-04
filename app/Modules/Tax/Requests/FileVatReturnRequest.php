<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Files a VAT return (F13.1). The permission check lives in
 * the controller (tax.manage); this request only validates
 * the period. The period is a date inside the month to file.
 */
final class FileVatReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period_start' => ['required', 'date'],
        ];
    }
}
