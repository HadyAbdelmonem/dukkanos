<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;
use App\Modules\Projects\Models\ProjectBoqLine;
use App\Modules\Projects\Services\ProjectFulfillmentService;
use App\Shared\Audit\AuditLogger;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Deletes one BOQ line (Batch C). A closed project never
 * changes, and a line that already delivered something (net
 * of posted returns) cannot be deleted — its fulfillment
 * history would silently vanish from the contract.
 */
final class DeleteBoqLineAction extends Action
{
    protected function handle(mixed ...$args): bool
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var ProjectBoqLine $line */
        /** @var User $actor */
        [$business, $project, $line, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($project->isClosed()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_closed'),
            ]);
        }

        foreach (app(ProjectFulfillmentService::class)->lineProgress($project) as $row) {
            if ((int) $row['line']->getKey() === (int) $line->getKey()
                && ! BigDecimal::of($row['delivered'])->isZero()) {
                throw ValidationException::withMessages([
                    'boq_line' => trans('projects.boq_line_delivered'),
                ]);
            }
        }

        return DB::transaction(function () use ($businessId, $project, $line, $actor): bool {
            $lineId = $line->getKey();
            $line->delete();

            AuditLogger::record('projects.boq_line_deleted', $project, [
                'boq_line_id' => $lineId,
            ], $actor, $businessId);

            return true;
        });
    }
}
