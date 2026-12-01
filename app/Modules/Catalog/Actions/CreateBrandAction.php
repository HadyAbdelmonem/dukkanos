<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a brand under a business (F3.1). The name is unique per
 * business (enforced by the unique index + the Form Request).
 *
 * @param  array{name: string, logo_path?: string|null}  $data
 */
final class CreateBrandAction extends Action
{
    protected function handle(mixed ...$args): Brand
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $brand = Brand::create([
            'business_id' => $business->getKey(),
            'name' => $data['name'],
            'logo_path' => $data['logo_path'] ?? null,
            'is_active' => true,
        ]);

        AuditLogger::record('brands.created', $brand, [], $actor, $business->getKey());

        return $brand;
    }
}
