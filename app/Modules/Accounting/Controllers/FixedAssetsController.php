<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounting\Actions\DisposeFixedAssetAction;
use App\Modules\Accounting\Actions\RegisterFixedAssetAction;
use App\Modules\Accounting\Actions\RunDepreciationAction;
use App\Modules\Accounting\Models\FixedAsset;
use App\Modules\Accounting\Requests\DisposeFixedAssetRequest;
use App\Modules\Accounting\Requests\RegisterFixedAssetRequest;
use App\Modules\Accounting\Requests\RunDepreciationRequest;
use App\Modules\Accounting\Services\FixedAssetService;
use App\Modules\Business\Controllers\ResolvesBusiness;
use App\Modules\Business\Models\Business;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Services\PermissionService;
use App\Modules\Parties\Models\Supplier;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fixed-asset register (F11.5): register assets, run monthly
 * straight-line depreciation, dispose. View gates on
 * `fixed_assets.view`; every mutation on `fixed_assets.manage`.
 */
final class FixedAssetsController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function index(int $business, Request $request): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.view'), 403);

        $search = trim((string) $request->query('search', ''));
        $status = (string) $request->query('status', '');
        $category = (string) $request->query('category', '');
        $statuses = [
            FixedAsset::STATUS_ACTIVE,
            FixedAsset::STATUS_DISPOSED,
            FixedAsset::STATUS_FULLY_DEPRECIATED,
        ];

        $assets = FixedAsset::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->with(['account', 'depreciations'])
            ->when($search !== '', fn ($query) => $query->where('name', 'like', '%'.$search.'%'))
            ->when(in_array($status, $statuses, true), fn ($query) => $query->where('status', $status))
            ->when(in_array($category, FixedAsset::CATEGORIES, true), fn ($query) => $query->where('category', $category))
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $assets->through(fn (FixedAsset $asset): array => $this->assetRow($businessModel, $asset));

        return Inertia::render('Accounting/FixedAssets/Index', [
            'business' => $businessModel,
            'assets' => $assets,
            'filters' => [
                'search' => $search !== '' ? $search : null,
                'status' => in_array($status, $statuses, true) ? $status : null,
                'category' => in_array($category, FixedAsset::CATEGORIES, true) ? $category : null,
            ],
            'statuses' => $statuses,
            'categories' => FixedAsset::CATEGORIES,
            'depreciationPreview' => $this->depreciationPreview(
                $businessModel,
                (string) $request->query('preview_period', ''),
            ),
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'),
            'currentMonth' => CarbonImmutable::now($businessModel->timezone)->format('Y-m'),
        ]);
    }

    /**
     * What a depreciation run for the period WOULD post,
     * computed with the same service rules the run uses —
     * nothing is posted here. Null for an invalid or
     * not-yet-completed period (the run itself refuses
     * those with an Arabic error).
     *
     * @return array{period: string, assets_count: int, total: string, assets: list<array{id: int, name: string, amount: string}>}|null
     */
    private function depreciationPreview(Business $businessModel, string $period): ?array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period)) {
            return null;
        }

        if ($period >= CarbonImmutable::now($businessModel->timezone)->format('Y-m')) {
            return null;
        }

        $rows = [];
        $total = BigDecimal::zero();

        $assets = FixedAsset::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('status', FixedAsset::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        foreach ($assets as $asset) {
            if (! FixedAssetService::isDepreciable($asset, $period)) {
                continue;
            }

            $amount = FixedAssetService::amountForPeriod($asset, $period);
            $total = $total->plus($amount);
            $rows[] = [
                'id' => (int) $asset->getKey(),
                'name' => $asset->name,
                'amount' => (string) $amount->toScale(4),
            ];
        }

        return [
            'period' => $period,
            'assets_count' => count($rows),
            'total' => (string) $total->toScale(4),
            'assets' => $rows,
        ];
    }

    public function create(int $business): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'), 403);

        return Inertia::render('Accounting/FixedAssets/Create', [
            'business' => $businessModel,
            'categories' => FixedAsset::CATEGORIES,
            'cashAccounts' => CashAccount::query()
                ->where('business_id', (int) $businessModel->getKey())
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('id')
                ->get(['id', 'name_ar', 'type']),
            'suppliers' => Supplier::query()
                ->where('business_id', (int) $businessModel->getKey())
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(int $business, RegisterFixedAssetRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'), 403);

        $asset = app(RegisterFixedAssetAction::class)(
            $businessModel,
            $request->validated(),
            $this->user(),
        );

        return redirect()
            ->route('businesses.accounting.fixed-assets.show', [$businessModel, $asset])
            ->with('success', trans('fixed_assets.registered_success'));
    }

    public function show(int $business, int $asset): Response
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.view'), 403);

        $assetModel = FixedAsset::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('id', $asset)
            ->with(['account', 'depreciations.journal', 'acquisitionJournal', 'disposalJournal'])
            ->firstOrFail();

        $posted = $assetModel->depreciations->keyBy('period');

        // The schedule walks every month from the first depreciable
        // month to the end of life. Posted months show the posted
        // amount + journal link; pending months show the planned
        // slice (the last month takes the remainder, so the plan
        // is recomputed as posted amounts accumulate).
        $schedule = [];
        $plannedTotal = FixedAssetService::depreciatedAmount($assetModel);
        $monthly = FixedAssetService::monthlyAmount($assetModel);
        $base = FixedAssetService::depreciableBase($assetModel);
        $cursor = CarbonImmutable::parse(FixedAssetService::firstDepreciationPeriod($assetModel).'-01');
        $last = CarbonImmutable::parse(FixedAssetService::lastDepreciationPeriod($assetModel).'-01');

        while ($cursor <= $last) {
            $period = $cursor->format('Y-m');
            $row = $posted->get($period);

            if ($row !== null) {
                $schedule[] = [
                    'period' => $period,
                    'status' => 'posted',
                    'amount' => (string) BigDecimal::of((string) $row->amount)->toScale(4),
                    'journal_id' => $row->journal_entry_id,
                ];
            } else {
                $isLast = $period === $last->format('Y-m');
                $planned = $isLast
                    ? $base->minus($plannedTotal)
                    : $monthly;
                $schedule[] = [
                    'period' => $period,
                    'status' => 'pending',
                    'amount' => (string) $planned->toScale(4),
                    'journal_id' => null,
                ];
                $plannedTotal = $plannedTotal->plus($planned);
            }

            $cursor = $cursor->addMonthNoOverflow();
        }

        return Inertia::render('Accounting/FixedAssets/Show', [
            'business' => $businessModel,
            'asset' => $this->assetRow($businessModel, $assetModel),
            'schedule' => $schedule,
            'canManage' => $this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'),
            'cashAccounts' => CashAccount::query()
                ->where('business_id', (int) $businessModel->getKey())
                ->where('status', CashAccount::STATUS_ACTIVE)
                ->orderBy('id')
                ->get(['id', 'name_ar', 'type']),
            'currentMonth' => CarbonImmutable::now($businessModel->timezone)->format('Y-m'),
        ]);
    }

    public function runDepreciation(int $business, RunDepreciationRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'), 403);

        $posted = app(RunDepreciationAction::class)(
            $businessModel,
            (string) $request->validated('period'),
            $this->user(),
        );

        return redirect()
            ->route('businesses.accounting.fixed-assets.index', [$businessModel])
            ->with('success', trans('fixed_assets.depreciation_run_success', ['count' => count($posted)]));
    }

    public function dispose(int $business, int $asset, DisposeFixedAssetRequest $request): RedirectResponse
    {
        $businessModel = $this->accessibleBusiness($business);
        abort_unless($this->permissions->userCan($this->user(), $businessModel, 'fixed_assets.manage'), 403);

        $assetModel = FixedAsset::query()
            ->where('business_id', (int) $businessModel->getKey())
            ->where('id', $asset)
            ->firstOrFail();

        app(DisposeFixedAssetAction::class)(
            $businessModel,
            $assetModel,
            $request->validated(),
            $this->user(),
        );

        return redirect()
            ->route('businesses.accounting.fixed-assets.show', [$businessModel, $assetModel])
            ->with('success', trans('fixed_assets.disposed_success'));
    }

    /** @return array<string, mixed> */
    private function assetRow(Business $businessModel, FixedAsset $asset): array
    {
        return [
            'id' => (int) $asset->getKey(),
            'name' => $asset->name,
            'category' => $asset->category,
            'account' => $asset->account !== null
                ? $asset->account->code.' — '.$asset->account->name_ar
                : null,
            'acquisition_date' => $asset->acquisition_date->toDateString(),
            'cost' => (string) BigDecimal::of((string) $asset->cost)->toScale(4),
            'salvage_value' => (string) BigDecimal::of((string) $asset->salvage_value)->toScale(4),
            'useful_life_months' => (int) $asset->useful_life_months,
            'status' => $asset->status,
            'book_value' => (string) FixedAssetService::bookValue($asset)->toScale(4),
            'depreciated' => (string) FixedAssetService::depreciatedAmount($asset)->toScale(4),
            'acquisition_journal_id' => $asset->acquisition_journal_entry_id,
            'disposed_at' => $asset->disposed_at?->toDateString(),
            'disposal_sale_amount' => $asset->disposal_sale_amount !== null
                ? (string) BigDecimal::of((string) $asset->disposal_sale_amount)->toScale(4)
                : null,
            'disposal_journal_id' => $asset->disposal_journal_entry_id,
            'notes' => $asset->notes,
            'url' => route('businesses.accounting.fixed-assets.show', [$businessModel, $asset]),
        ];
    }
}
