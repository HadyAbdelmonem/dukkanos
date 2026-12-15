<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\ArchiveBranchAction;
use App\Modules\Business\Actions\CreateBranchAction;
use App\Modules\Business\Actions\UnarchiveBranchAction;
use App\Modules\Business\Actions\UpdateBranchAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BranchSettings;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\CreateBranchRequest;
use App\Modules\Business\Requests\UpdateBranchRequest;
use App\Modules\Business\Support\BranchSettingDefinitions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Branch screens (F2.3, memberships in F2.4). Branches are always
 * resolved through their business, which is itself resolved through
 * the user's active memberships — a foreign business or branch id
 * 404s before any policy runs.
 */
final class BranchController extends Controller
{
    use ResolvesBusiness;

    public function create(int $business): Response
    {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('createBranch', $business);

        return Inertia::render('Branch/Create', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
        ]);
    }

    public function store(
        int $business,
        CreateBranchRequest $request,
        CreateBranchAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);

        Gate::authorize('createBranch', $business);

        $branch = $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.branches.show', [$business, $branch])
            ->with('success', trans('business.branch_created'));
    }

    public function show(int $business, int $branch): Response
    {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('view', $branch);

        $branch->load('settings');

        return Inertia::render('Branch/Show', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'branch' => [
                'id' => $branch->id,
                'name_ar' => $branch->name_ar,
                'name_en' => $branch->name_en,
                'status' => $branch->status,
                'effective_timezone' => $branch->effectiveTimezone(),
            ],
            'settings' => $branch->settings->map(fn (BranchSettings $setting) => [
                'setting_key' => $setting->setting_key,
                'label' => BranchSettingDefinitions::labelFor($setting->setting_key),
                'setting_value' => $setting->setting_value,
            ])->values(),
            'canEditBranch' => Gate::allows('update', $branch),
            'canArchiveBranch' => Gate::allows('archive', $branch),
            'canUnarchiveBranch' => Gate::allows('unarchive', $branch),
            'allowedKeys' => config('branch_settings.allowed_keys', []),
            'settingDefinitions' => BranchSettingDefinitions::all(),
        ]);
    }

    public function edit(int $business, int $branch): Response
    {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('update', $branch);

        return Inertia::render('Branch/Edit', [
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
            ],
            'branch' => [
                'id' => $branch->id,
                'name_ar' => $branch->name_ar,
                'name_en' => $branch->name_en,
                'status' => $branch->status,
            ],
        ]);
    }

    public function update(
        int $business,
        int $branch,
        UpdateBranchRequest $request,
        UpdateBranchAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('update', $branch);

        $action($branch, $request->validated(), $this->user());

        return redirect()->route('businesses.branches.show', [$business, $branch])
            ->with('success', trans('business.branch_updated'));
    }

    public function archive(
        int $business,
        int $branch,
        ArchiveBranchAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('archive', $branch);

        $action($branch, $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.branch_archived'));
    }

    public function unarchive(
        int $business,
        int $branch,
        UnarchiveBranchAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('unarchive', $branch);

        $action($branch, $this->user());

        return redirect()->route('businesses.branches.show', [$business, $branch])
            ->with('success', trans('business.branch_unarchived'));
    }

    private function branchOf(Business $business, int $id): Branch
    {
        /** @var Branch $branch */
        $branch = $business->branches()->findOrFail($id);

        return $branch;
    }
}
