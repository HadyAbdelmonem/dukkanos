<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Archive a brand (F3.1). Archiving only flips `is_active` —
 * products keep their brand link (their `brand_id` FK is
 * nullOnDelete, not cascade), and the brand is no longer offered
 * for new products. The brand can be re-activated by updating
 * `is_active` back to true.
 */
final class ArchiveBrandAction extends Action
{
    protected function handle(mixed ...$args): Brand
    {
        /** @var Brand $brand */
        /** @var User $actor */
        [$brand, $actor] = $args;

        $brand->update(['is_active' => false]);

        AuditLogger::record('brands.archived', $brand, [
            'is_active' => ['old' => true, 'new' => false],
        ], $actor, $brand->business_id);

        return $brand;
    }
}
