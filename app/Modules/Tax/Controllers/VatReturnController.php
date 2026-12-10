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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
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

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        $this->authorizeTax($businessModel);

        [$start, $end] = $this->monthBounds($businessModel, null);

        // Search by period: YYYY or YYYY-MM.
        $search = trim((string) $request->query('search', ''));
        $searchYear = null;
        $searchMonth = null;

        if (preg_match('/^(\d{4})(?:-(\d{2}))?$/', $search, $matches) === 1) {
            $searchYear = (int) $matches[1];
            $searchMonth = isset($matches[2]) ? (int) $matches[2] : null;
        }

        $filed = VatReturn::query()
            ->where('business_id', $businessModel->getKey())
            ->where('status', VatReturn::STATUS_FILED)
            ->when($search !== '' && $searchYear === null, fn ($query) => $query->whereRaw('1 = 0'))
            ->when($searchYear !== null, fn ($query) => $query->whereYear('period_start', $searchYear))
            ->when($searchMonth !== null, fn ($query) => $query->whereMonth('period_start', $searchMonth))
            ->orderBy('period_start', 'desc')
            ->paginate(25)
            ->withQueryString();

        $filed->through(fn (VatReturn $return): array => [
            'id' => $return->getKey(),
            'period_start' => $return->period_start->format('Y-m-d'),
            'period_end' => $return->period_end->format('Y-m-d'),
            'status' => $return->status,
            'output_vat' => (string) $return->output_vat,
            'input_vat' => (string) $return->input_vat,
            'net_payable' => (string) $return->net_payable,
            'filed_at' => $return->filed_at?->toIso8601String(),
        ]);

        return Inertia::render('Business/Tax/VatReturns/Index', [
            'business' => [
                'id' => $businessModel->id,
                'name' => $businessModel->name,
            ],
            'vatEnabled' => (bool) ($businessModel->settings()->first()->vat_enabled ?? false),
            'current' => $this->returnPayload($businessModel, $start, $end),
            'filed' => $filed,
            'filters' => ['search' => $search !== '' ? $search : null],
        ]);
    }

    public function show(int $business, string $period): Response
    {
        // A period is YYYY-MM or a real YYYY-MM-DD date; anything
        // else (e.g. 2026-02-31, which passes the route shape)
        // is a 404, not a Carbon parse 500.
        if (preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/', $period, $matches) !== 1
            || ! checkdate((int) $matches[2], (int) ($matches[3] ?? 1), (int) $matches[1])) {
            abort(404);
        }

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

            return $this->withSourceLabels(array_merge($breakdown, [
                'id' => $filed->getKey(),
                'status' => VatReturn::STATUS_FILED,
                'filed_at' => $filed->filed_at?->toIso8601String(),
            ]));
        }

        return $this->withSourceLabels(array_merge(
            $this->returns->compute($business, $start, $end),
            ['id' => null, 'status' => VatReturn::STATUS_DRAFT, 'filed_at' => null],
        ));
    }

    /**
     * Arabic label for each unmatched GL line's source type,
     * from the accounting source catalogue; an unknown type
     * gets a generic label instead of raw English.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withSourceLabels(array $payload): array
    {
        $lines = $payload['unmatched_gl_lines'] ?? [];

        if (is_array($lines)) {
            $payload['unmatched_gl_lines'] = array_map(function (mixed $line): mixed {
                if (is_array($line) && isset($line['source_type'])) {
                    $key = 'accounting.source_type_'.(string) $line['source_type'];
                    $line['source_label'] = Lang::has($key)
                        ? trans($key)
                        : trans('vat_returns.source_unknown');
                }

                return $line;
            }, $lines);
        }

        return $payload;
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
