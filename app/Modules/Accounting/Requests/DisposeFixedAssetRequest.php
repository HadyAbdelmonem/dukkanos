<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * @property-read string $disposal_date
 * @property-read string $sale_amount
 * @property-read int|null $cash_account_id
 * @property-read string|null $notes
 */
final class DisposeFixedAssetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'disposal_date' => ['required', 'date'],
            'sale_amount' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'cash_account_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
