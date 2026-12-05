<?php

declare(strict_types=1);

namespace App\Modules\Projects\Services;

use App\Modules\Business\Models\Business;
use App\Modules\Projects\Models\Project;
use Illuminate\Validation\ValidationException;

/**
 * The D2 link guard (F15.2): a document (quotation, order,
 * invoice, return, expense) may link to a project only when
 * the project belongs to the business AND is `active` — a
 * completed / cancelled / on-hold project refuses every new
 * link. When the chain already implies a project (an order
 * from a quotation, an invoice from an order, a return from
 * an invoice), an explicit project that disagrees with the
 * inherited one is refused — the chain has one project.
 */
final class ProjectLinkGuard
{
    /**
     * @return int|null the resolved project id, or null when no project is linked
     */
    public function resolveForLink(Business $business, ?int $projectId, ?int $inheritedProjectId = null): ?int
    {
        if ($projectId !== null && $inheritedProjectId !== null && $projectId !== $inheritedProjectId) {
            throw ValidationException::withMessages([
                'project_id' => trans('projects.project_mismatch'),
            ]);
        }

        $resolved = $projectId ?? $inheritedProjectId;

        if ($resolved === null) {
            return null;
        }

        $project = Project::query()
            ->where('business_id', (int) $business->getKey())
            ->find($resolved);

        if ($project === null) {
            throw ValidationException::withMessages([
                'project_id' => trans('projects.project_foreign'),
            ]);
        }

        if (! $project->isActive()) {
            throw ValidationException::withMessages([
                'project_id' => trans('projects.project_not_active'),
            ]);
        }

        return (int) $project->getKey();
    }
}
