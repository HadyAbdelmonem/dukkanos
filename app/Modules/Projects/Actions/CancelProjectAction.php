<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Projects\Models\Project;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a project (F15.2, D6): active / on_hold → cancelled.
 * Like closing, it blocks every new link through the guard
 * (D2); documents already linked are untouched.
 */
final class CancelProjectAction extends Action
{
    protected function handle(mixed ...$args): Project
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var User $actor */
        [$business, $project, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($project->isClosed()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_closed'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $project, $actor): Project {
            $project->update(['status' => Project::STATUS_CANCELLED]);

            AuditLogger::record('projects.project_cancelled', $project, [
                'code' => $project->code,
            ], $actor, $businessId);

            return $project->fresh();
        });
    }
}
