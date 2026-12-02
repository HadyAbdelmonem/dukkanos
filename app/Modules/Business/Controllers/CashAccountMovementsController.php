<?php

declare(strict_types=1);

namespace App\Modules\Business\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Business\Models\CashAccount;
use App\Modules\Business\Models\CashAccountMovement;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cash-account ledger page (F5.7): the
 * account's movements in posting order
 * with the running balance per row. The
 * running balance is computed in the query
 * order, never stored — a stored balance
 * would drift. Scoped to the account in
 * the URL; a foreign account 404s (E5.19).
 */
final class CashAccountMovementsController extends Controller
{
    use ResolvesBusiness;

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
        $rows = $movements->getCollection()->map(function (CashAccountMovement $movement) use (&$running): array {
            // Both posted and reversed rows count (see balanceFor):
            // a reversal movement is real money, and its original is
            // undone by it, not by being excluded.
            $running = $running->plus(BigDecimal::of($movement->signed_amount));

            return [
                'id' => $movement->getKey(),
                'movement_number' => $movement->movement_number,
                'direction' => $movement->direction,
                'signed_amount' => $movement->signed_amount,
                'currency' => $movement->currency,
                'movement_type' => $movement->movement_type,
                'source_type' => $movement->source_type,
                'source_number' => $movement->source_number,
                'method_code' => $movement->method?->code,
                'external_reference' => $movement->external_reference,
                'transaction_at' => $movement->transaction_at->toDateTimeString(),
                'posting_status' => $movement->posting_status,
                'running_balance' => (string) $running->toScale(4),
            ];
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
