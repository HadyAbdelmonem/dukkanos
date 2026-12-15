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
 * Puts a project on hold (Batch C): active → on_hold. BOQ
 * lines may still be added/edited while on hold; new document
 * links and BOQ quotations require active (the link guard).
 */
final class HoldProjectAction extends Action
{
    protected function handle(mixed ...$args): Project
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var User $actor */
        [$business, $project, $actor] = $args;

        $businessId = (int) $business->getKey();

        if (! $project->isActive()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_not_active'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $project, $actor): Project {
            $project->update(['status' => Project::STATUS_ON_HOLD]);

            AuditLogger::record('projects.project_held', $project, [
                'code' => $project->code,
            ], $actor, $businessId);

            return $project->fresh();
        });
    }
}
