<?php

declare(strict_types=1);

namespace App\Shared\Quantity;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

/**
 * Quantity value object (F1.5, §2 fixed decisions).
 *
 * - Quantity is a `Brick\Math\BigDecimal` in the product's base unit —
 *   never a binary float. There is deliberately NO float entry point.
 * - Internal scale is always 3 (`DECIMAL(18,3)` storage, max 15 integer
 *   digits). Inputs with more than 3 decimal places are REJECTED, not
 *   silently rounded.
 * - Negative values are allowed at this level: returns, adjustments and
 *   reversals are negative quantities. Whether a negative quantity is
 *   permitted in a given operation is a domain rule, enforced by the
 *   feature that uses it — not by this value object.
 */
final class Quantity implements JsonSerializable
{
    /** Storage scale: DECIMAL(18,3). */
    public const STORAGE_SCALE = 3;

    /** Maximum integer digits storable in DECIMAL(18,3). */
    public const MAX_INTEGER_DIGITS = 15;

    private static ?BigDecimal $maxAmount = null;

    private function __construct(
        private readonly BigDecimal $amount,
    ) {}

    /**
     * @throws InvalidArgumentException on a non-decimal string, more than
     *                                  3 decimal places, or an out-of-range amount.
     */
    public static function fromString(string $amount): self
    {
        if (! preg_match('/^-?\d+(?:\.\d{1,3})?$/', $amount)) {
            throw new InvalidArgumentException(
                "Invalid quantity '{$amount}': expected a plain decimal string with at most 3 decimal places.",
            );
        }

        return new self(self::checked(BigDecimal::of($amount)->toScale(self::STORAGE_SCALE)));
    }

    public static function fromInt(int $amount): self
    {
        return new self(self::checked(BigDecimal::of($amount)->toScale(self::STORAGE_SCALE)));
    }

    public static function zero(): self
    {
        return new self(BigDecimal::zero()->toScale(self::STORAGE_SCALE));
    }

    public function amount(): BigDecimal
    {
        return $this->amount;
    }

    /** Storage form: exactly 3 decimals, e.g. `2.500`. */
    public function toStorageString(): string
    {
        return $this->amount->toScale(self::STORAGE_SCALE)->__toString();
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
        return new self($this->amount->abs()->toScale(self::STORAGE_SCALE));
    }

    public function add(self $other): self
    {
        return new self(self::checked($this->amount->plus($other->amount)->toScale(self::STORAGE_SCALE)));
    }

    public function subtract(self $other): self
    {
        return new self(self::checked($this->amount->minus($other->amount)->toScale(self::STORAGE_SCALE)));
    }

    /**
     * Multiply by a plain decimal factor (string or int — never float).
     * Result is rounded to storage scale, half-up.
     */
    public function multiplyBy(string|int $factor): self
    {
        return new self(self::checked($this->amount->multipliedBy(self::factor($factor))->toScale(self::STORAGE_SCALE, RoundingMode::HalfUp)));
    }

    /**
     * Divide by a plain decimal divisor (string or int — never float).
     * Result is rounded to storage scale, half-up.
     */
    public function divideBy(string|int $divisor): self
    {
        $divisorDecimal = self::factor($divisor);

        if ($divisorDecimal->isZero()) {
            throw new InvalidArgumentException('Cannot divide a quantity by zero.');
        }

        return new self(self::checked($this->amount->dividedBy($divisorDecimal, self::STORAGE_SCALE, RoundingMode::HalfUp)));
    }

    public function equals(self $other): bool
    {
        return $this->amount->isEqualTo($other->amount);
    }

    public function compareTo(self $other): int
    {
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

    private static function factor(string|int $value): BigDecimal
    {
        $text = (string) $value;

        if (! preg_match('/^-?\d+(?:\.\d+)?$/', $text)) {
            throw new InvalidArgumentException("Invalid decimal factor '{$text}': expected a plain decimal string or integer.");
        }

        return BigDecimal::of($text);
    }

    private static function checked(BigDecimal $amount): BigDecimal
    {
        self::$maxAmount ??= BigDecimal::of('999999999999999.999');

        if ($amount->abs()->isGreaterThan(self::$maxAmount)) {
            throw new InvalidArgumentException(
                "Quantity {$amount} exceeds the DECIMAL(18,3) range (max 999999999999999.999).",
            );
        }

        return $amount->toScale(self::STORAGE_SCALE);
    }
}
