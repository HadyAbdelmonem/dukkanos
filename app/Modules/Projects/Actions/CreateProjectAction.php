<?php

declare(strict_types=1);

namespace App\Modules\Projects\Actions;

use App\Actions\Action;
use App\Modules\Business\Models\Business;
use App\Modules\Identity\Models\User;
use App\Modules\Parties\Models\Customer;
use App\Modules\Projects\Models\Project;
use App\Shared\Audit\AuditLogger;
use App\Shared\Sequences\DocumentNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a project (F15.2, D1): the client must belong to the
 * business; the code is the next PRJ-0001 number for the
 * business. The project starts `active`.
 */
final class CreateProjectAction extends Action
{
    protected function handle(mixed ...$args): Project
    {
        /** @var Business $business */
        /** @var array{customer_id: int, name: string, site_address?: string|null, start_date?: string|null, expected_end_date?: string|null, notes?: string|null} $data */
        /** @var User $actor */
        [$business, $data, $actor] = $args;

        $businessId = (int) $business->getKey();

        /** @var Customer|null $customer */
        $customer = Customer::query()
            ->where('business_id', $businessId)
            ->find((int) $data['customer_id']);

        if ($customer === null) {
            throw ValidationException::withMessages([
                'customer_id' => trans('sales.customer_foreign'),
            ]);
        }

        $code = app(DocumentNumberService::class)->next($businessId, null, 'project', 'PRJ-', 4);

        return DB::transaction(function () use ($businessId, $customer, $code, $data, $actor): Project {
            $project = Project::create([
                'business_id' => $businessId,
                'customer_id' => $customer->getKey(),
                'code' => $code,
                'name' => $data['name'],
                'site_address' => $data['site_address'] ?? null,
                'start_date' => $data['start_date'] ?? null,
                'expected_end_date' => $data['expected_end_date'] ?? null,
                'status' => Project::STATUS_ACTIVE,
                'notes' => $data['notes'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            AuditLogger::record('projects.project_created', $project, [
                'code' => $code,
                'customer_id' => $customer->getKey(),
            ], $actor, $businessId);

            return $project;
        });
    }
}
