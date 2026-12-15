<?php

declare(strict_types=1);

namespace App\Modules\Sales\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Sales\Actions\ChangeWarrantyClaimStatusAction;
use App\Modules\Sales\Actions\FileWarrantyClaimAction;
use App\Modules\Sales\Models\Warranty;
use App\Modules\Sales\Models\WarrantyClaim;
use App\Modules\Sales\Requests\ChangeWarrantyClaimStatusRequest;
use App\Modules\Sales\Requests\StoreWarrantyClaimRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Warranty claims (F8.15): filing a claim on an active, unexpired
 * warranty, and moving a claim through its status flow. The expired
 * / voided refusals are business rules the actions answer with a
 * 422, not authorization failures.
 */
final class WarrantyClaimsController extends Controller
{
    use ResolvesBusiness;

    public function store(StoreWarrantyClaimRequest $request, int $business, int $warranty): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $warrantyModel = Warranty::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->findOrFail($warranty);

        Gate::authorize('claim', [Warranty::class, $businessModel, $warrantyModel]);

        $claim = app(FileWarrantyClaimAction::class)(
            $businessModel, $warrantyModel, (string) $request->validated('description'), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['claim' => $claim->fresh()], 201);
        }

        return redirect()
            ->route('businesses.sales.warranties.show', [
                'business' => $businessModel->getKey(),
                'warranty' => $warrantyModel->getKey(),
            ])
            ->with('success', __('warranty.claim_filed'));
    }

    public function changeStatus(ChangeWarrantyClaimStatusRequest $request, int $business, int $warranty, int $claim): RedirectResponse|JsonResponse
    {
        $businessModel = self::accessibleBusiness($business);

        $claimModel = WarrantyClaim::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('warranty_id', $warranty)
            ->findOrFail($claim);

        Gate::authorize('claimStatus', [Warranty::class, $businessModel, $claimModel]);

        $updated = app(ChangeWarrantyClaimStatusAction::class)(
            $businessModel, $claimModel, $request->validated(), $request->user(),
        );

        if ($request->wantsJson()) {
            return response()->json(['claim' => $updated]);
        }

        return redirect()
            ->route('businesses.sales.warranties.show', [
                'business' => $businessModel->getKey(),
                'warranty' => $warranty,
            ])
            ->with('success', __('warranty.claim_status_changed'));
    }
}
