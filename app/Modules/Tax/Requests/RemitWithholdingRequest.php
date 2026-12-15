<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Remits the withheld tax to the ETA for one Form 41 quarter
 * (F13.2). The permission check lives in the controller
 * (tax.manage); this request only validates the quarter and
 * the cash account the remittance is paid from.
 */
final class RemitWithholdingRequest extends FormRequest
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
            'cash_account_id' => ['required', 'integer'],
        ];
    }
}
