<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use App\Modules\Accounting\Models\FixedAsset;
use Illuminate\Foundation\Http\FormRequest;

/**
 * @property-read string $name
 * @property-read string $category
 * @property-read string $acquisition_date
 * @property-read string $cost
 * @property-read string|null $salvage_value
 * @property-read int $useful_life_months
 * @property-read string $payment
 * @property-read int|null $cash_account_id
 * @property-read int|null $supplier_id
 * @property-read string|null $notes
 */
final class RegisterFixedAssetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'category' => ['required', 'string', 'in:'.implode(',', FixedAsset::CATEGORIES)],
            'acquisition_date' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'max:99999999999999', 'min:0.0001'],
            'salvage_value' => ['nullable', 'numeric', 'max:99999999999999', 'min:0'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:600'],
            'payment' => ['required', 'string', 'in:cash,credit'],
            'cash_account_id' => ['nullable', 'integer', 'required_if:payment,cash'],
            'supplier_id' => ['nullable', 'integer', 'required_if:payment,credit'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
