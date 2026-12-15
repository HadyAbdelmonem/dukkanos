<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\CashAccountStatementService;
use App\Shared\Attribution\AttributionPresenter;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cash-account ledger page (F5.7, statement columns F9.1): the
 * account's movements in posting order with the running balance
 * per row. The running balance is computed in the query order,
 * never stored — a stored balance would drift. Scoped to the
 * account in the URL; a foreign account 404s (E5.19).
 */
final class CashAccountMovementsController extends Controller
{
    use ResolvesBusiness;

    public function __construct(
        private readonly CashAccountStatementService $statement,
    ) {}

    public function index(int $business, int $account, Request $request): Response
    {
        $business = $this->accessibleBusiness($business);

        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('id', $account)
            ->firstOrFail();

        Gate::authorize('viewLedger', $account);

        // Batch C: period + direction filters inside the page.
        $direction = (string) $request->query('direction', '');
        $dateFrom = $this->parseDate($request->query('date_from'));
        $dateTo = $this->parseDate($request->query('date_to'));

        $movements = CashAccountMovement::query()
            ->where('cash_account_id', $account->getKey())
            ->when(in_array($direction, [CashAccountMovement::DIRECTION_IN, CashAccountMovement::DIRECTION_OUT], true),
                fn ($query) => $query->where('direction', $direction))
            ->when($dateFrom !== null, fn ($query) => $query->where('transaction_at', '>=', $dateFrom->startOfDay()))
            ->when($dateTo !== null, fn ($query) => $query->where('transaction_at', '<=', $dateTo->endOfDay()))
            ->with('method')
            // The TRUE running balance after each row: opening +
            // every posted/reversed movement up to that row,
            // regardless of page or filter (a page-local sum
            // restarts at the opening balance on page 2).
            ->select('cash_account_movements.*')
            ->selectRaw(
                '(select coalesce(sum(m2.signed_amount), 0) from cash_account_movements m2 '
                .'where m2.cash_account_id = cash_account_movements.cash_account_id '
                .'and m2.id <= cash_account_movements.id '
                .'and m2.posting_status in (?, ?)) as cumulative_amount',
                [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED],
            )
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $cumulative = $movements->getCollection()
            ->mapWithKeys(fn (CashAccountMovement $movement) => [$movement->getKey() => $movement->getAttribute('cumulative_amount')]);
        $opening = BigDecimal::of($account->opening_balance);
        $enriched = $this->statement->enrich($movements->getCollection());
        $attributionById = $movements->getCollection()
            ->mapWithKeys(fn (CashAccountMovement $movement) => [$movement->getKey() => AttributionPresenter::for($movement, $business)]);
        $rows = collect($enriched)->map(function (array $row) use ($cumulative, $opening, $attributionById): array {
            $running = $opening->plus(BigDecimal::of((string) ($cumulative[$row['id']] ?? '0')));

            return [...$row, 'running_balance' => (string) $running->toScale(4), 'attribution' => $attributionById[$row['id']] ?? []];
        });

        $movements->setCollection($rows);

        return Inertia::render('Business/CashAccounts/Movements', [
            'business' => ['id' => $business->getKey(), 'name' => $business->name],
            'account' => [
                'id' => $account->getKey(),
                'name_ar' => $account->name_ar,
                'name_en' => $account->name_en,
                'currency' => $account->currency,
                'balance' => CashAccountMovement::balanceFor($account),
            ],
            'movements' => $movements,
            'filters' => [
                'direction' => in_array($direction, [CashAccountMovement::DIRECTION_IN, CashAccountMovement::DIRECTION_OUT], true) ? $direction : null,
                'date_from' => $dateFrom?->toDateString(),
                'date_to' => $dateTo?->toDateString(),
            ],
        ]);
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, 'Africa/Cairo');
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
