<?php

declare(strict_types=1);

namespace App\Shared\Money;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Money value object (F1.5, §2 fixed decisions).
 *
 * - Amount is a `Brick\Math\BigDecimal` — never a binary float. There is
 *   deliberately NO float entry point: `fromString()` is the only way in,
 *   and it rejects anything that is not a plain decimal string.
 * - Internal scale is always 4 (`DECIMAL(18,4)` storage). Display scale is
 *   2, rounded half-up, applied only at display / tax-line computation —
 *   never early: intermediate arithmetic stays at scale 4.
 * - Inputs with more than 4 decimal places are REJECTED, not silently
 *   rounded (use `fromRoundedString()` when rounding is explicitly wanted).
 * - Amounts outside the `DECIMAL(18,4)` range (max 14 integer digits) are
 *   rejected, so a value object can never hold a value the database cannot
 *   store.
 * - Currency is an ISO 4217 code (EGP default for the pilot). Arithmetic
 *   across currencies throws — converting is a domain operation, not an
 *   operator.
 */
final class Money implements JsonSerializable
{
    /** Storage scale: DECIMAL(18,4). */
    public const STORAGE_SCALE = 4;

    /** Display scale: 2 decimals. */
    public const DISPLAY_SCALE = 2;

    /** Maximum integer digits storable in DECIMAL(18,4). */
    public const MAX_INTEGER_DIGITS = 14;

    private static ?BigDecimal $maxAmount = null;

    private function __construct(
        private readonly BigDecimal $amount,
        private readonly string $currency,
    ) {}

    /**
     * @throws InvalidArgumentException on a non-decimal string, more than
     *                                  4 decimal places, a non-ISO currency code, or an out-of-range amount.
     */
    public static function fromString(string $amount, string $currency): self
    {
        if (! preg_match('/^-?\d+(?:\.\d{1,4})?$/', $amount)) {
            throw new InvalidArgumentException(
                "Invalid money amount '{$amount}': expected a plain decimal string with at most 4 decimal places.",
            );
        }

        return new self(self::checked(BigDecimal::of($amount)->toScale(self::STORAGE_SCALE)), self::checkedCurrency($currency));
    }

    /**
     * Build from an explicitly rounded string (half-up to 4 decimals).
     * Use only when the caller has decided rounding is correct here.
     */
    public static function fromRoundedString(string $amount, string $currency): self
    {
        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $amount)) {
            throw new InvalidArgumentException("Invalid money amount '{$amount}': expected a plain decimal string.");
        }

        return new self(self::checked(BigDecimal::of($amount)->toScale(self::STORAGE_SCALE, RoundingMode::HalfUp)), self::checkedCurrency($currency));
    }

    /** Build from whole cents (2-decimal units, e.g. 125050 = 1250.50). */
    public static function fromCents(int $cents, string $currency): self
    {
        $amount = BigDecimal::of($cents)
            ->dividedBy(100, self::STORAGE_SCALE, RoundingMode::Unnecessary);

        return new self(self::checked($amount), self::checkedCurrency($currency));
    }

    public static function zero(string $currency): self
    {
        return new self(BigDecimal::zero()->toScale(self::STORAGE_SCALE), self::checkedCurrency($currency));
    }

    public function amount(): BigDecimal
    {
        return $this->amount;
    }

    public function currency(): string
    {
        return $this->currency;
    }

    /** Storage form: exactly 4 decimals, e.g. `1250.5000`. */
    public function toStorageString(): string
    {
        return $this->amount->toScale(self::STORAGE_SCALE)->__toString();
    }

    /** Display form: 2 decimals, half-up, e.g. `1250.50`. */
    public function toDisplayString(): string
    {
        return $this->amount->toScale(self::DISPLAY_SCALE, RoundingMode::HalfUp)->__toString();
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function isPositive(): bool
    {
        return $this->amount->isPositive();
    }

    public function abs(): self
    {
        return new self($this->amount->abs()->toScale(self::STORAGE_SCALE), $this->currency);
    }

    public function add(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount->plus($other->amount)->toScale(self::STORAGE_SCALE)), $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self(self::checked($this->amount->minus($other->amount)->toScale(self::STORAGE_SCALE)), $this->currency);
    }

    /**
     * Multiply by a plain decimal factor (string or int — never float).
     * Result is rounded to storage scale, half-up.
     */
    public function multiplyBy(string|int $factor): self
    {
        $factorDecimal = self::factor($factor);

        return new self(self::checked($this->amount->multipliedBy($factorDecimal)->toScale(self::STORAGE_SCALE, RoundingMode::HalfUp)), $this->currency);
    }

    /**
     * Divide by a plain decimal divisor (string or int — never float).
     * Result is rounded to storage scale, half-up.
     */
    public function divideBy(string|int $divisor): self
    {
        $divisorDecimal = self::factor($divisor);

        if ($divisorDecimal->isZero()) {
            throw new InvalidArgumentException('Cannot divide money by zero.');
        }

        return new self(self::checked($this->amount->dividedBy($divisorDecimal, self::STORAGE_SCALE, RoundingMode::HalfUp)), $this->currency);
    }

    /**
     * Percentage of this amount (e.g. tax): `amount * rate / 100`, rounded
     * to 2 decimals half-up — the §2 per-line tax rule.
     */
    public function percentage(string $ratePercent): self
    {
        $rate = self::factor($ratePercent);

        $tax = $this->amount
            ->multipliedBy($rate)
            ->dividedBy(100, self::DISPLAY_SCALE, RoundingMode::HalfUp)
            ->toScale(self::STORAGE_SCALE);

        return new self(self::checked($tax), $this->currency);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount->isEqualTo($other->amount);
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compareTo($other->amount);
    }

    public function isGreaterThan(self $other): bool
    {
        return $this->compareTo($other) > 0;
    }

    public function isLessThan(self $other): bool
    {
        return $this->compareTo($other) < 0;
    }

    /**
     * JSON form: the storage decimal string — never a float (§2 API contract).
     */
    public function jsonSerialize(): string
    {
        return $this->toStorageString();
    }

    public function __toString(): string
    {
        return $this->toStorageString();
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Cannot combine money in {$this->currency} with money in {$other->currency}: convert first.",
            );
        }
    }

    private static function factor(string|int $value): BigDecimal
    {
        $text = (string) $value;

        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $text)) {
            throw new InvalidArgumentException("Invalid decimal factor '{$text}': expected a plain decimal string or integer.");
        }

        return BigDecimal::of($text);
    }

    private static function checkedCurrency(string $currency): string
    {
        $code = mb_strtoupper($currency);

        if (! preg_match('/^[A-Z]{3}$/', $code)) {
            throw new InvalidArgumentException("Invalid currency code '{$currency}': expected a 3-letter ISO 4217 code.");
        }

        return $code;
    }

    private static function checked(BigDecimal $amount): BigDecimal
    {
        self::$maxAmount ??= BigDecimal::of('99999999999999.9999');

        if ($amount->abs()->isGreaterThan(self::$maxAmount)) {
            throw new InvalidArgumentException(
                "Money amount {$amount} exceeds the DECIMAL(18,4) range (max 99999999999999.9999).",
            );
        }

        return $amount->toScale(self::STORAGE_SCALE);
    }
}
