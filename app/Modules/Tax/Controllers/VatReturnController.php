<?php

declare(strict_types=1);

namespace App\Modules\Tax\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Tax\Actions\FileVatReturnAction;
use App\Modules\Tax\Models\VatReturn;
use App\Modules\Tax\Requests\FileVatReturnRequest;
use App\Modules\Tax\Services\VatReturnService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The VAT return (F13.1): the monthly return, its
 * reconciliation with the GL, and the filing that freezes it.
 * Everything here is `tax.manage` (owner/manager/accountant —
 * the F3.9 permission for the tax area).
 */
final class VatReturnController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly VatReturnService $returns,
    ) {}

    public function index(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        [$start, $end] = $this->monthBounds($businessModel, null);

        return Inertia::render('Business/Tax/VatReturns/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'vatEnabled' => (bool) ($businessModel->settings()->first()->vat_enabled ?? false),
            'current' => $this->returnPayload($businessModel, $start, $end),
            'filed' => VatReturn::query()
                ->where('business_id', $businessModel->getKey())
                ->where('status', VatReturn::STATUS_FILED)
                ->orderBy('period_start', 'desc')
                ->limit(24)
                ->get()
                ->map(fn (VatReturn $return): array => [
                    'id' => $return->getKey(),
                    'period_start' => $return->period_start->format('Y-m-d'),
                    'period_end' => $return->period_end->format('Y-m-d'),
                    'output_vat' => (string) $return->output_vat,
                    'input_vat' => (string) $return->input_vat,
                    'net_payable' => (string) $return->net_payable,
                    'filed_at' => $return->filed_at?->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    public function show(int $business, string $period): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        [$start, $end] = $this->monthBounds($businessModel, $period);

        return Inertia::render('Business/Tax/VatReturns/Show', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'vatEnabled' => (bool) ($businessModel->settings()->first()->vat_enabled ?? false),
            'return' => $this->returnPayload($businessModel, $start, $end),
        ]);
    }

    public function file(int $business, FileVatReturnRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        [$start] = $this->monthBounds($businessModel, (string) $request->validated('period_start'));

        app(FileVatReturnAction::class)($businessModel, $start, $this->user());

        return redirect()
            ->route('businesses.vat-returns.show', [
                'business' => $businessModel->getKey(),
                'period' => $start->format('Y-m-d'),
            ])
            ->with('success', trans('vat_returns.filed'));
    }

    /** @return array<string, mixed> */
    private function returnPayload(Business $business, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $filed = VatReturn::query()
            ->where('business_id', $business->getKey())
            ->whereDate('period_start', $start->format('Y-m-d'))
            ->where('status', VatReturn::STATUS_FILED)
            ->first();

        if ($filed !== null) {
            // A filed return is frozen: show the stored numbers.
            $breakdown = $filed->breakdown ?? [];

            return array_merge($breakdown, [
                'id' => $filed->getKey(),
                'status' => VatReturn::STATUS_FILED,
                'filed_at' => $filed->filed_at?->toIso8601String(),
            ]);
        }

        return array_merge(
            $this->returns->compute($business, $start, $end),
            ['id' => null, 'status' => VatReturn::STATUS_DRAFT, 'filed_at' => null],
        );
    }

    /**
     * The month bounds in the business timezone: [first day of
     * the month, first day of the next month). A null period
     * means the current month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function monthBounds(Business $business, ?string $period): array
    {
        $tz = $business->settings()->first()->timezone ?? 'Africa/Cairo';
        $at = $period === null
            ? CarbonImmutable::now($tz)
            : CarbonImmutable::parse($period, $tz);

        $start = $at->startOfMonth();
        $end = $start->addMonth();

        return [$start, $end];
    }

    private function authorizeTax(Business $business): void
    {
        abort_unless(
            $this->permissions->userCan($this->user(), $business, 'tax.manage'),
            403,
        );
    }
}
