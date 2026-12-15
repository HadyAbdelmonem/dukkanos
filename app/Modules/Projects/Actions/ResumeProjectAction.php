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
 * Resumes a held project (Batch C): on_hold → active.
 */
final class ResumeProjectAction extends Action
{
    protected function handle(mixed ...$args): Project
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var User $actor */
        [$business, $project, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($project->status !== Project::STATUS_ON_HOLD) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_not_on_hold'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $project, $actor): Project {
            $project->update(['status' => Project::STATUS_ACTIVE]);

            AuditLogger::record('projects.project_resumed', $project, [
                'code' => $project->code,
            ], $actor, $businessId);

            return $project->fresh();
        });
    }
}
