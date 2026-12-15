<?php

declare(strict_types=1);

namespace App\Modules\Tax\Services;

/**
 * Signs an ETA document (F13.4). The real signature is a
 * CAdES-BES detached signature produced by the taxpayer's
 * HSM/USB token (e.g. Egypt Trust eSeal) — a Phase 16 item.
 * Until it exists, only the null signer is bound: it signs
 * nothing and marks the payload `sandbox_unsigned`, and the
 * submit action refuses production with it.
 */
interface DocumentSigner
{
    /**
     * @param  array<string, mixed>  $document
     * @return array<string, mixed> the document with its signature attached
     */
    public function sign(array $document): array;

    public function isNull(): bool;
}
