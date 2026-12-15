<?php

declare(strict_types=1);

namespace App\Modules\Catalog\Actions;

use App\Actions\Action;
use App\Modules\Catalog\Models\Unit;
use App\Modules\Identity\Models\User;
use App\Shared\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

/**
 * Delete a unit of measure (F3.2). Refused while any product uses
 * it. An unused unit may be hard-deleted: units carry no history
 * of their own, and posted snapshots preserve the unit's display
 * name, so a deleted unit cannot corrupt a posted document.
 */
final class DeleteUnitAction extends Action
{
    protected function handle(mixed ...$args): mixed
    {
        /** @var Unit $unit */
        /** @var User $actor */
        [$unit, $actor] = $args;

        if ($unit->productUnits()->exists()) {
            throw ValidationException::withMessages([
                'unit' => trans('units.unit_in_use'),
            ]);
        }

        $businessId = $unit->business_id;

        $unit->delete();

        AuditLogger::record('units.deleted', $unit, [
            'name_ar' => ['old' => $unit->name_ar, 'new' => null],
        ], $actor, $businessId);

        return null;
    }
}
