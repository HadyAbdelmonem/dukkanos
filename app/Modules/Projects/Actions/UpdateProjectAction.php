<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Models\Project;
use App\Shared\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Edits a project's own data (Batch C): the same fields as
 * creation. The customer must belong to the business; a
 * completed / cancelled project is closed and cannot change.
 * The code and status are never edited here.
 */
final class UpdateProjectAction extends Action
{
    protected function handle(mixed ...$args): Project
    {
        /** @var Business $business */
        /** @var Project $project */
        /** @var array{customer_id: int, name: string, site_address?: string|null, start_date?: string|null, expected_end_date?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $project, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        if ($project->isClosed()) {
            throw ValidationException::withMessages([
                'project' => trans('projects.project_closed'),
            ]);
        }

        /** @var Customer|null $customer */
        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $data['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.customer_foreign'),
            ]);
        }

        return DB::transaction(function () use ($businessId, $project, $customer, $data, $actor): Project {
            $project->update([
                'customer_id' => $customer->getKey(),
                'name' => $data['name'],
                'site_address' => $data['site_address'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'expected_end_date' => $data['expected_end_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);

            AuditLogger::record('projects.project_updated', $project, [
                'code' => $project->code,
                'customer_id' => $customer->getKey(),
            ], $actor, $businessId);

            return $project->fresh();
        });
    }
}
