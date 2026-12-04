<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\Business;
use Illuminate\Encryption\Encrypter;

/**
 * The tenant-scoped backup key (F12.11, E12.13). The key is DERIVED
 * at runtime from the app key + the business id (HKDF) — no key
 * material is stored anywhere, and no key travels with the backup
 * objects. A backup decrypts only with the app key + the business
 * id, so a backup from business A cannot be decrypted as business B.
 */
final class BackupKeyService
{
    public function encrypterFor(Business $business): Encrypter
    {
        $appKey = (string) config('app.key');

        // config('app.key') is `base64:...` — decode it to the raw
        // 32 bytes first; HKDF then derives the tenant key.
        $raw = str_starts_with($appKey, 'base64:')
            ? (string) base64_decode(substr($appKey, 7), true)
            : $appKey;

        $tenantKey = hash_hkdf('sha256', $raw, 32, 'dukkanos-backup', (string) $business->getKey());

        return new Encrypter($tenantKey, 'AES-256-CBC');
    }
}
