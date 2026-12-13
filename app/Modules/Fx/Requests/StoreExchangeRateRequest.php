<?php

declare(strict_types=1);

namespace App\Modules\Fx\Requests;

use App\Modules\Fx\Support\Currencies;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Records an exchange rate (F14.1). The permission check
 * lives in the controller (fx.manage); this request only
 * validates the rate. The rate and the effective_from are
 * immutable once created — a change is a NEW record, and
 * recording one auto-closes the previous open-ended rate
 * of the same currency.
 */
final class StoreExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'currency' => ['required', 'string', 'size:3', 'in:'.implode(',', Currencies::codes())],
            'rate' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'effective_from' => ['required', 'date'],
        ];
    }
}
