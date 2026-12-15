<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Records the Drive release-gate approval reference (F12.12): the
 * reference to Google's written approval document. The permission
 * check lives in the controller (backup.manage + owner); this
 * request only validates the shape of the reference.
 */
final class RecordDriveApprovalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'approval_ref' => ['required', 'string', 'max:500'],
        ];
    }
}
