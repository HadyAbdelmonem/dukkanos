<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

/**
 * The null signer (F13.4): signs nothing. A document signed
 * by it carries no signature and is marked `sandbox_unsigned`
 * — it may only go to the ETA preprod sandbox, never to
 * production. The real HSM/CAdES signer is a Phase 16 item.
 */
final class NullDocumentSigner implements DocumentSigner
{
    public function sign(array $document): array
    {
        $document['signature'] = null;
        $document['sandbox_unsigned'] = true;

        return $document;
    }

    public function isNull(): bool
    {
        return true;
    }
}
