<?php

declare(strict_types=1);

namespace App\Modules\Tax\Requests;

use App\Modules\Tax\Models\StampDutyRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creates a manual stamp duty assessment (F13.3) — a receipt
 * or a contract, assessed by hand (the sales invoice is
 * assessed automatically at posting). The permission check
 * lives in the controller (tax.manage); this request only
 * validates the assessment.
 */
final class StoreStampDutyAssessmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rule_id' => ['required', 'integer'],
            'document_type' => ['required', 'string', 'in:'.StampDutyRule::DOCUMENT_RECEIPT.','.StampDutyRule::DOCUMENT_CONTRACT],
            'base_amount' => ['required', 'numeric', 'max:99999999999999', 'min:0'],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
