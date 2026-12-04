<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use App\Modules\Tax\Models\EinvoiceConnection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The ETA connection form (F13.4). The seller TIN is 9
 * digits; the branch id is the ETA branch id for this
 * business. The client credentials are stored encrypted and
 * are never rendered back to the browser.
 */
final class StoreEinvoiceConnectionRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'environment' => ['required', 'string', 'in:'.implode(',', EinvoiceConnection::ENVIRONMENTS)],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'max:255'],
            'seller_tin' => ['required', 'string', 'digits:9'],
            'branch_id' => ['required', 'string', 'max:64'],
            'webhook_secret' => ['nullable', 'string', 'max:255'],
        ];
    }
}
