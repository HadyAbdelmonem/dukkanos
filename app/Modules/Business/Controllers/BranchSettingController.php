<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Actions\SetBranchSettingAction;
use App\Modules\Business\Models\Branch;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Requests\SetBranchSettingRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/** Branch setting write (F2.3). One key at a time, upserted. */
final class BranchSettingController extends Controller
{
    use ResolvesBusiness;

    public function store(
        int $business,
        int $branch,
        SetBranchSettingRequest $request,
        SetBranchSettingAction $action,
    ): RedirectResponse {
        $business = $this->accessibleBusiness($business);
        $branch = $this->branchOf($business, $branch);

        Gate::authorize('setSetting', $branch);

        $validated = $request->validated();

        $action($branch, $validated['setting_key'], $validated['setting_value'] ?? null, $this->user());

        return back()->with('success', trans('business.branch_setting_saved'));
    }

    private function branchOf(Business $business, int $id): Branch
    {
        /** @var Branch $branch */
        $branch = $business->branches()->findOrFail($id);

        return $branch;
    }
}
