<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Recording the counted/statement actual per account. An account
 * omitted from the payload keeps its current actual; an explicit
 * null clears it back to unmeasured. Unknown account ids are
 * ignored by the service (it iterates the close's lines).
 */
final class RecordActualsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'actuals' => ['required', 'array'],
            'actuals.*.cash_account_id' => ['required', 'integer'],
            'actuals.*.actual_close' => ['nullable', 'numeric', 'min:0'],
        ];
    }
}
