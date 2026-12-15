<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Requests;

use App\Modules\Parties\Models\Customer;
use App\Modules\Parties\Models\Supplier;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CreateManualJournalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'posted_at' => ['required', 'date'],
            'currency' => ['required', 'string', 'size:3'],
            'exchange_rate' => ['required', 'numeric', 'max:99999999999999', 'gt:0'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'description' => ['nullable', 'string', 'max:512'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.gl_account_id' => ['required', 'integer', 'exists:chart_of_accounts,id'],
            'lines.*.debit' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:512'],
            'lines.*.party_id' => ['nullable', 'integer'],
            'lines.*.party_type' => ['nullable', 'string', Rule::in(['customer', 'supplier'])],
        ];
    }

    /**
     * Per-line checks the generic rules cannot express, reported
     * on the exact line field so the form shows them inline:
     * exactly one side per line, and a party that belongs to
     * this business (id and type together).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $businessId = (int) $this->route('business');
            $lines = $this->input('lines');

            if (! is_array($lines)) {
                return;
            }

            foreach ($lines as $index => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $debit = is_numeric($line['debit'] ?? null) ? (float) $line['debit'] : 0.0;
                $credit = is_numeric($line['credit'] ?? null) ? (float) $line['credit'] : 0.0;

                if (($debit > 0) === ($credit > 0)) {
                    $validator->errors()->add(
                        "lines.{$index}.debit",
                        trans('accounting.journal_invalid_side'),
                    );
                }

                $partyId = $line['party_id'] ?? null;
                $partyType = $line['party_type'] ?? null;

                if (($partyId === null) xor ($partyType === null)) {
                    $validator->errors()->add(
                        "lines.{$index}.party_id",
                        trans('accounting.journal_invalid_party'),
                    );
                } elseif ($partyId !== null && in_array($partyType, ['customer', 'supplier'], true)) {
                    $exists = $partyType === 'customer'
                        ? Customer::query()->where('business_id', $businessId)->whereKey((int) $partyId)->exists()
                        : Supplier::query()->where('business_id', $businessId)->whereKey((int) $partyId)->exists();

                    if (! $exists) {
                        $validator->errors()->add(
                            "lines.{$index}.party_id",
                            trans('accounting.journal_invalid_party'),
                        );
                    }
                }
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('currency'))) {
            $this->merge(['currency' => strtoupper($this->input('currency'))]);
        }
    }
}
