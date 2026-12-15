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
 * Closes a project (F15.2, D6): active / on_hold → completed.
 * After closing, the link guard (D2) refuses every new
 * quotation / order / invoice / return / expense on it.
 * Documents already linked are untouched.
 */
final class CloseProjectAction extends Action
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
            $project->update(['status' => Project::STATUS_COMPLETED]);

            AuditLogger::record('projects.project_closed', $project, [
                'code' => $project->code,
            ], $actor, $businessId);

            return $project->fresh();
        });
    }
}
