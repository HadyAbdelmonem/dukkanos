<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Records a deduction certificate (F13.2). The certificate
 * is a free-text reference + date: the shop issues it to the
 * supplier (a payable deduction) or the customer issues it
 * to the shop (a receivable deduction). The system generates
 * no certificate numbers.
 */
final class UpdateWithholdingCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'certificate_number' => ['nullable', 'string', 'max:100'],
            'certificate_date' => ['nullable', 'date'],
        ];
    }
}
