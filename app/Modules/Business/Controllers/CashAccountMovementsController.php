<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Services\CashAccountStatementService;
use Brick\Math\BigDecimal;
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

    public function index(int $business, int $account): Response
    {
        $business = $this->accessibleBusiness($business);

        $account = CashAccount::query()
            ->where('business_id', $business->getKey())
            ->where('id', $account)
            ->firstOrFail();

        Gate::authorize('viewLedger', $account);

        $movements = CashAccountMovement::query()
            ->where('cash_account_id', $account->getKey())
            ->with('method')
            ->orderBy('id')
            ->paginate(25);

        $running = BigDecimal::of($account->opening_balance);
        $enriched = $this->statement->enrich($movements->getCollection());
        $rows = collect($enriched)->map(function (array $row) use (&$running): array {
            // Both posted and reversed rows count (see balanceFor):
            // a reversal movement is real money, and its original is
            // undone by it, not by being excluded.
            $running = $running->plus(BigDecimal::of($row['signed_amount']));

            return [...$row, 'running_balance' => (string) $running->toScale(4)];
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
        ]);
    }
}
