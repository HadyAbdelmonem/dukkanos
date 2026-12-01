<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\ArchiveBranchAction;
use App\Modules\Business\Actions\CreateBranchAction;
use App\Modules\Business\Actions\UpdateBranchAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\BranchSettings;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\CreateBranchRequest;
use App\Modules\Business\Requests\UpdateBranchRequest;
use App\Modules\Identity\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Branch screens (F2.3). Branches are always resolved through their
 * business, which is itself resolved scoped to the owner — a foreign
 * business or branch id 404s before any policy runs.
 */
final class BranchController extends Controller
{
    public function create(int $business): Response
    {
        $business = $this->ownedBusiness($business);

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
        $business = $this->ownedBusiness($business);

        $branch = $action($business, $request->validated(), $this->user());

        return redirect()->route('businesses.branches.show', [$business, $branch])
            ->with('success', trans('business.branch_created'));
    }

    public function show(int $business, int $branch): Response
    {
        $business = $this->ownedBusiness($business);
        $branch = $this->ownedBranch($business, $branch);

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
                'setting_value' => $setting->setting_value,
            ])->values(),
            'allowedKeys' => config('branch_settings.allowed_keys', []),
        ]);
    }

    public function edit(int $business, int $branch): Response
    {
        $business = $this->ownedBusiness($business);
        $branch = $this->ownedBranch($business, $branch);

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
        $business = $this->ownedBusiness($business);
        $branch = $this->ownedBranch($business, $branch);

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
        $business = $this->ownedBusiness($business);
        $branch = $this->ownedBranch($business, $branch);

        Gate::authorize('archive', $branch);

        $action($branch, $this->user());

        return redirect()->route('businesses.show', $business)
            ->with('success', trans('business.branch_archived'));
    }

    private function ownedBusiness(int $id): Business
    {
        /** @var Business $business */
        $business = Business::where('owner_user_id', $this->user()->getKey())
            ->findOrFail($id);

        return $business;
    }

    private function ownedBranch(Business $business, int $id): Branch
    {
        /** @var Branch $branch */
        $branch = $business->branches()->findOrFail($id);

        return $branch;
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
