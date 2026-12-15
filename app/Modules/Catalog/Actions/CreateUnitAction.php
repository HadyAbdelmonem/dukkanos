<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Create a unit of measure under a business (F3.2). Precision is
 * 0–3 (enforced by the Form Request).
 *
 * @param  array{name_ar: string, name_en?: string|null, symbol: string, precision?: int}  $data
 */
final class CreateUnitAction extends Action
{
    protected function handle(mixed ...$args): Unit
    {
        /** @var Business $business */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $unit = Unit::create([
            'business_id' => $business->getKey(),
            'name_ar' => $data['name_ar'],
            'name_en' => $data['name_en'] ?? null,
            'symbol' => $data['symbol'],
            'precision' => $data['precision'] ?? 0,
        ]);

        AuditLogger::record('units.created', $unit, [], $actor, $business->getKey());

        return $unit;
    }
}
