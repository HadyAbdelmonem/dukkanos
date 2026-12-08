<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Accounting\Actions\SeedDefaultChartOfAccountsAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Services\PermissionService;
use Illuminate\Console\Command;

/**
 * Seeds the default chart template for one
 * business (F4.1, ops helper). Idempotent: a
 * second run creates nothing. The audit actor is
 * the business's owner-role member.
 */
final class SeedChartCommand extends Command
{
    protected $signature = 'accounting:seed-chart {business : The business id}';

    protected $description = 'Seed the default chart of accounts for a business (idempotent).';

    public function handle(): int
    {
        $business = Business::query()->findOrFail((int) $this->argument('business'));

        $ownerRole = app(PermissionService::class)->ownerRole($business);
        // Roles live in the member_roles pivot (BusinessMember::roles()),
        // not as a column on business_members — the old where('role_id')
        // query always failed with "Unknown column 'role_id'".
        $actor = $ownerRole === null ? null : BusinessMember::query()
            ->where('business_id', $business->getKey())
            ->whereHas('roles', fn ($query) => $query->where('roles.id', $ownerRole->getKey()))
            ->first()?->user;

        if ($actor === null) {
            $this->error('The business has no owner member to audit the seeding against.');

            return self::FAILURE;
        }

        $created = app(SeedDefaultChartOfAccountsAction::class)(
            $business,
            $actor,
        );

        $this->info('Created '.count($created).' accounts.');

        return self::SUCCESS;
    }
}
