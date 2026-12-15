<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Brand;
use App\Modules\Catalog\Support\ProductSearchTextService;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a brand (F3.1). Renaming a brand rebuilds the search text
 * of every product carrying it.
 *
 * @param  array{name?: string, logo_path?: string|null, is_active?: bool}  $data
 */
final class UpdateBrandAction extends Action
{
    protected function handle(mixed ...$args): Brand
    {
        /** @var Brand $brand */
        /** @var User $actor */
        [$brand, $data, $actor] = $args;

        $before = $brand->only(['name', 'logo_path', 'is_active']);

        $brand->update(array_filter([
            'name' => $data['name'] ?? null,
            'logo_path' => $data['logo_path'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        if (isset($data['name']) && $data['name'] !== $before['name']) {
            $service = app(ProductSearchTextService::class);
            foreach ($brand->products()->get() as $product) {
                $service->rebuild($product);
            }
        }

        $after = $brand->fresh()->only(['name', 'logo_path', 'is_active']);
        $changes = [];
        foreach ($after as $field => $new) {
            if ($before[$field] !== $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('brands.updated', $brand, $changes, $actor, $brand->business_id);

        return $brand;
    }
}
