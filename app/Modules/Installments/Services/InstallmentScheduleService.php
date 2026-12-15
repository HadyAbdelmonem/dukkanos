<?php

declare(strict_types=1);

namespace App\Modules\Installments\Services;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The installment schedule math (F15.1) — pure, no I/O.
 * Equal installments; the LAST row absorbs the rounding
 * remainder so Σ rows = the contract balance exactly (the
 * landed-cost remainder rule). The first due date is the
 * start date + one interval.
 */
final class InstallmentScheduleService
{
    /**
     * @return list<array{number: int, due_date: CarbonImmutable, amount: string}>
     */
    public function generate(BigDecimal $balance, int $count, string $interval, CarbonImmutable $startDate): array
    {
        $share = $balance->dividedBy($count, 4, RoundingMode::HalfUp);
        $allocated = BigDecimal::zero();
        $rows = [];

        for ($number = 1; $number <= $count; $number++) {
            $amount = $number === $count
                ? $balance->minus($allocated)
                : $share;

            $rows[] = [
                'number' => $number,
                'due_date' => $this->dueDate($startDate, $interval, $number),
                'amount' => (string) $amount->toScale(4, RoundingMode::HalfUp),
            ];

            $allocated = $allocated->plus($amount);
        }

        return $rows;
    }

    public function dueDate(CarbonImmutable $startDate, string $interval, int $number): CarbonImmutable
    {
        return $interval === 'weekly'
            ? $startDate->addWeeks($number)
            : $startDate->addMonthsNoOverflow($number);
    }
}
