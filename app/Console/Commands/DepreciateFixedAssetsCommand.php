<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Accounting\Actions\RunDepreciationAction;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\BusinessMember;
use App\Modules\Business\Support\RoleTemplates;
use App\Modules\Identity\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * Monthly depreciation run (F11.5, D9): posts the previous Cairo
 * month's straight-line depreciation for every business. A
 * refusal for one business (e.g. a closed period) is reported
 * and never stops the run for the others.
 */
final class DepreciateFixedAssetsCommand extends Command
{
    protected $signature = 'assets:depreciate';

    protected $description = 'Post last month\'s straight-line depreciation for all businesses.';

    public function handle(): int
    {
        $tz = 'Africa/Cairo';
        $period = CarbonImmutable::now($tz)->subMonthNoOverflow()->format('Y-m');

        $ran = 0;
        $failed = 0;

        foreach (Business::query()->orderBy('id')->get() as $business) {
            // The actor is the business owner (the depreciation
            // journals are system postings on their behalf; the
            // owner holds fixed_assets.manage by template).
            $actor = BusinessMember::query()
                ->where('business_id', $business->getKey())
                ->where('status', BusinessMember::STATUS_ACTIVE)
                ->whereHas('memberRoles.role', fn ($query) => $query->where('template', RoleTemplates::TEMPLATE_OWNER))
                ->orderBy('id')
                ->first()?->user;

            if (! $actor instanceof User) {
                $this->warn("Business {$business->getKey()}: no owner user, skipped.");

                continue;
            }

            try {
                $posted = app(RunDepreciationAction::class)($business, $period, $actor);
                $ran += count($posted);
            } catch (ValidationException $e) {
                $failed++;
                $this->error("Business {$business->getKey()}: ".implode(', ', $e->errors()['period'] ?? ['refused']));
            }
        }

        $this->info("Depreciation for {$period}: {$ran} slice(s) posted, {$failed} business(es) failed.");

        return self::SUCCESS;
    }
}
