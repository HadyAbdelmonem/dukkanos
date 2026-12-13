<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\Alert;
use App\Modules\Business\Models\ApprovalRequest;
use App\Modules\Business\Services\DashboardService;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Payments\Models\InternalTransfer;
use App\Modules\Sales\Services\PriceApprovalService;
use App\Shared\Dates\DisplayDate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * The owner mobile home (F12.5, PWA read-only).
 *
 * One compact screen over the sources that already exist: today's KPIs
 * from DashboardService, the open alerts (F10.5), the pending internal
 * transfers (the one approval the owner can actually decide from the
 * phone — the transfer approve endpoint), and the recent price-override
 * trail read-only. Discount approval itself is inline at the POS (F8.5),
 * so there is no pending discount inbox to show and no new decide
 * endpoint is added. The only write the page exposes is the transfer
 * approve POST; everything else is a link to a read page.
 */
final class MobileHomeController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly DashboardService $dashboard,
    ) {}

    public function show(int $business): InertiaResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'dashboard.view'), 403);

        $tz = $businessModel->timezone ?: 'Africa/Cairo';
        $today = CarbonImmutable::now($tz)->toDateString();

        $dashboard = $this->dashboard->forPeriod($businessModel, $today, $today, null, $this->user());

        $alerts = Alert::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', Alert::STATUS_OPEN)
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $transfers = InternalTransfer::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', InternalTransfer::STATUS_PENDING_APPROVAL)
            ->with(['fromAccount:id,name_ar,name_en', 'toAccount:id,name_ar,name_en'])
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $overrides = ApprovalRequest::query()
            ->where('business_id', $businessModel->getKey())
            ->where('action', PriceApprovalService::ACTION_PRICE_OVERRIDE)
            ->where('status', ApprovalRequest::STATUS_APPROVED)
            ->orderByDesc('decided_at')
            ->limit(5)
            ->get(['id', 'amount', 'decided_at']);

        return Inertia::render('Business/MobileHome', [
            'business' => [
                'id' => $businessModel->getKey(),
                'name' => $businessModel->name,
            ],
            'today' => $today,
            'dashboard' => $dashboard,
            'alerts' => $alerts->map(fn (Alert $alert) => [
                'id' => $alert->getKey(),
                'severity' => $alert->severity,
                'title' => trans($alert->title_key, DisplayDate::params($alert->title_params ?? [])),
                'url' => $alert->url,
                'created_at' => $alert->created_at?->toDateTimeString(),
            ])->all(),
            'pendingTransfers' => $transfers->map(fn (InternalTransfer $transfer) => [
                'id' => $transfer->getKey(),
                'transfer_number' => $transfer->transfer_number,
                'amount' => $transfer->amount,
                'currency' => $transfer->currency,
                'from_account' => $transfer->fromAccount?->name_ar,
                'to_account' => $transfer->toAccount?->name_ar,
                'approve_url' => "/businesses/{$businessModel->getKey()}/internal-transfers/{$transfer->getKey()}/approve",
            ])->all(),
            'recentOverrides' => $overrides->map(fn (ApprovalRequest $request) => [
                'id' => $request->getKey(),
                // ApprovalRequest carries no decimal cast on amount, so
                // format it explicitly — the page must show 10.0000, not 10.
                'amount' => BigDecimal::of((string) $request->amount)->toScale(4)->__toString(),
                'decided_at' => $request->decided_at,
            ])->all(),
        ]);
    }
}
