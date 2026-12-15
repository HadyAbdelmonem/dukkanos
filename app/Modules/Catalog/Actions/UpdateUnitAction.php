<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;

/**
 * Update a unit of measure (F3.2). Renaming a unit never rewrites
 * history: posted snapshots preserve the display name as it was
 * (see `UnitSnapshot`), so no snapshot rebuild happens here.
 *
 * @param  array{name_ar?: string, name_en?: string|null, symbol?: string, precision?: int}  $data
 */
final class UpdateUnitAction extends Action
{
    protected function handle(mixed ...$args): Unit
    {
        /** @var Unit $unit */
        /** @var User $actor */
        [$unit, $data, $actor] = $args;

        $before = $unit->only(['name_ar', 'name_en', 'symbol', 'precision']);

        $unit->update(array_filter([
            'name_ar' => $data['name_ar'] ?? null,
            'name_en' => $data['name_en'] ?? null,
            'symbol' => $data['symbol'] ?? null,
            'precision' => $data['precision'] ?? null,
        ], fn ($v, $k) => array_key_exists($k, $data), ARRAY_FILTER_USE_BOTH));

        $after = $unit->fresh()->only(array_keys($before));
        $changes = [];
        foreach ($after as $field => $new) {
            if ((string) $before[$field] !== (string) $new) {
                $changes[$field] = ['old' => $before[$field], 'new' => $new];
            }
        }

        AuditLogger::record('units.updated', $unit, $changes, $actor, $unit->business_id);

        return $unit;
    }
}
