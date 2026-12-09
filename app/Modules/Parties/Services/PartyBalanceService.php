<?php

declare(strict_types=1);

namespace App\Modules\Parties\Services;

use App\Modules\Business\Models\Business;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The party card/list balance (Parties/Finance Batch B).
 * No new accounting definition: the balance is the existing
 * PartyStatementService closing balance over the party's
 * whole life (opening + charges − posted payments, so an
 * overpayment shows as a negative credit), and the overdue
 * amount is the existing AgingService total outstanding
 * minus its current bucket. Callers pass only the parties
 * on the displayed page (or the one party on its card), so
 * the per-party statement/aging reads stay bounded by the
 * page size instead of the whole party table.
 */
final class PartyBalanceService
{
    public function __construct(
        private readonly PartyStatementService $statements,
        private readonly AgingService $aging,
    ) {}

    /**
     * @return array{balance: string, overdue: string, aging: array{party: array{id: int, name: string, code: string}, as_of: string, rows: list<array{type: string, number: string|null, due_at: string, total: string, outstanding: string, bucket: string}>, buckets: array{current: string, days_1_30: string, days_31_60: string, days_61_90: string, days_90_plus: string}, total_outstanding: string}}
     */
    public function forParty(Business $business, string $partyType, int $partyId): array
    {
        $today = CarbonImmutable::now();

        $statement = $this->statements->forParty(
            $business,
            $partyType,
            $partyId,
            CarbonImmutable::parse('1970-01-01'),
            $today,
        );

        $aging = $this->aging->forParty($business, $partyType, $partyId, $today);

        $overdue = BigDecimal::of($aging['total_outstanding'])
            ->minus(BigDecimal::of($aging['buckets']['current']));

        return [
            'balance' => $statement['closing_balance'],
            'overdue' => (string) $overdue->toScale(4),
            'aging' => $aging,
        ];
    }

    /**
     * @param  list<int>  $partyIds
     * @return array<int, array{balance: string, overdue: string}>
     */
    public function forParties(Business $business, string $partyType, array $partyIds): array
    {
        $balances = [];

        foreach ($partyIds as $partyId) {
            $result = $this->forParty($business, $partyType, $partyId);
            $balances[$partyId] = [
                'balance' => $result['balance'],
                'overdue' => $result['overdue'],
            ];
        }

        return $balances;
    }
}
