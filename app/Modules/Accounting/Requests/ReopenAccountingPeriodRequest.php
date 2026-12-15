<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Reopening a closed period (F11.2/E11.6) needs
 * a reason — it is stored in the audit row, so a
 * reopen is always explainable.
 */
final class ReopenAccountingPeriodRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }
}
