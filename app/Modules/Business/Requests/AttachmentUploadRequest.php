<?php

declare(strict_types=1);

namespace App\Modules\Business\Requests;

use App\Modules\Business\Services\AttachmentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Attachment upload validation (F2.7, E2.9). Three layers:
 * 1. `mimes:` — the extension must match the file's real MIME
 *    (finfo), so a renamed executable fails.
 * 2. `max:` — the hard ceiling from config (10 MB).
 * 3. After-hook — the per-kind limit (images 5 MB) and the
 *    malformed-file check (images must decode, PDFs must start
 *    with `%PDF-`), both read from the same config/service the
 *    upload path uses, so the layers can never disagree.
 */
final class AttachmentUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var array<string, array{extensions: array<int, string>}> $kinds */
        $kinds = config('attachments.kinds', []);
        $extensions = [];

        foreach ($kinds as $spec) {
            $extensions = array_merge($extensions, $spec['extensions']);
        }

        return [
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', $extensions),
                'max:'.((int) config('attachments.max_kb', 10240)),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $file = $this->file('file');

            if ($file === null || ! $file->isValid()) {
                return;
            }

            $mime = (string) $file->getMimeType();
            $maxKb = AttachmentService::maxKbForMime($mime);

            if ($maxKb === null) {
                $validator->errors()->add('file', __('attachments.invalid_type'));

                return;
            }

            if ($file->getSize() > $maxKb * 1024) {
                $validator->errors()->add('file', __('attachments.too_large', ['max' => $maxKb / 1024]));
            }

            if (! AttachmentService::isWellFormed($file)) {
                $validator->errors()->add('file', __('attachments.malformed'));
            }
        });
    }
}
