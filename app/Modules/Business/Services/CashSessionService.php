<?php

declare(strict_types=1);

namespace App\Modules\Business\Services;

use App\Modules\Business\Models\CashAccountMovement;
use App\Modules\Business\Models\CashSession;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * F9.2: the cash-session window math. A session never owns
 * movements — it reads the account's ledger inside its window,
 * so the ledger stays the single source of truth.
 *
 * Expected closing = the float the cashier counted at open + the
 * window's net movements (inflows minus outflows). The window
 * ends at the close submission; a locked session's numbers cannot
 * drift because later movements fall outside it.
 */
final class CashSessionService
{
    /** Egyptian denominations accepted in a denomination count. */
    public const DENOMINATIONS = ['200', '100', '50', '20', '10', '5', '1', '0.5'];

    /**
     * The session window's movements, in posting order. Only the
     * session's own account is read (E9.1) — InstaPay, Vodafone
     * Cash, bank and card clearing balances never enter the count.
     *
     * @return array<int, CashAccountMovement>
     */
    public function windowMovements(CashSession $session): array
    {
        $end = $session->closed_at !== null
            ? CarbonImmutable::instance($session->closed_at)
            : CarbonImmutable::now();

        return CashAccountMovement::query()
            ->where('cash_account_id', $session->cash_account_id)
            ->whereIn('posting_status', [CashAccountMovement::STATUS_POSTED, CashAccountMovement::STATUS_REVERSED])
            ->where('transaction_at', '>=', CarbonImmutable::instance($session->opened_at))
            ->where('transaction_at', '<=', $end)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /** The expected closing: float + the window's net movements. */
    public function expectedClosing(CashSession $session): string
    {
        $net = BigDecimal::zero();

        foreach ($this->windowMovements($session) as $movement) {
            $net = $net->plus(BigDecimal::of($movement->signed_amount));
        }

        return (string) BigDecimal::of($session->float_amount)->plus($net)->toScale(4);
    }

    /**
     * The window broken out by movement type, for the show page:
     * receipts, safe drops (internal transfers out) and payouts.
     *
     * @return array{inflows: string, outflows: string, drops: string, payouts: string, receipts: string, count: int}
     */
    public function windowSummary(CashSession $session): array
    {
        $inflows = BigDecimal::zero();
        $outflows = BigDecimal::zero();
        $drops = BigDecimal::zero();
        $payouts = BigDecimal::zero();
        $receipts = BigDecimal::zero();

        $movements = $this->windowMovements($session);

        foreach ($movements as $movement) {
            $amount = BigDecimal::of($movement->signed_amount);

            if ($movement->direction === CashAccountMovement::DIRECTION_IN) {
                $inflows = $inflows->plus($amount);
                $receipts = $receipts->plus($amount);
            } else {
                $outflows = $outflows->plus($amount->negated());
            }

            if ($movement->movement_type === 'internal_transfer_out') {
                $drops = $drops->plus($amount->negated());
            }

            if ($movement->movement_type === 'expense_payout') {
                $payouts = $payouts->plus($amount->negated());
            }
        }

        return [
            'inflows' => (string) $inflows->toScale(4),
            'outflows' => (string) $outflows->toScale(4),
            'drops' => (string) $drops->toScale(4),
            'payouts' => (string) $payouts->toScale(4),
            'receipts' => (string) $receipts->toScale(4),
            'count' => count($movements),
        ];
    }

    /**
     * The total of a denomination count. Keys are the denomination
     * face values, values are non-negative integer counts.
     *
     * @param  array<string, int>  $denominations
     */
    public function denominationsTotal(array $denominations): string
    {
        $total = BigDecimal::zero();

        foreach ($denominations as $face => $count) {
            $total = $total->plus(
                BigDecimal::of((string) $face)->multipliedBy($count)
            );
        }

        return (string) $total->toScale(4, RoundingMode::HalfUp);
    }

    /**
     * Validates a denomination count: known faces only, integer
     * counts of zero or more.
     *
     * @param  array<string, mixed>  $denominations
     */
    public static function validDenominations(array $denominations): bool
    {
        if ($denominations === []) {
            return false;
        }

        foreach ($denominations as $face => $count) {
            if (! in_array((string) $face, self::DENOMINATIONS, true)) {
                return false;
            }

            if (! is_int($count) && ! (is_string($count) && ctype_digit($count))) {
                return false;
            }

            if ((int) $count < 0) {
                return false;
            }
        }

        return true;
    }
}
