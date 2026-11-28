<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

use InvalidArgumentException;

/**
 * An amount of money in one currency.
 *
 * The amount is kept as a decimal string, never a float: binary floats
 * can't represent most decimal fractions exactly (0.1 + 0.2 != 0.3), and a
 * bank library must not lose or invent a single haléř. Arithmetic, when it
 * is ever needed, belongs to the caller (e.g. bcmath or the database).
 */
final readonly class Money
{
    /** Canonical form: optional minus, no leading zeros, "." as separator. */
    public string $amount;

    public string $currency;

    public function __construct(string $amount, string $currency)
    {
        if (preg_match('/^([+-]?)(\d+)(?:\.(\d+))?$/', $amount, $m) !== 1) {
            throw new InvalidArgumentException("Invalid amount \"{$amount}\": expected a decimal number with '.' as the separator.");
        }

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new InvalidArgumentException("Invalid currency \"{$currency}\": expected an ISO 4217 code such as CZK.");
        }

        $integer = ltrim($m[2], '0') ?: '0';
        $fraction = $m[3] ?? '';
        $isZero = $integer === '0' && trim($fraction, '0') === '';
        $sign = ($m[1] === '-' && ! $isZero) ? '-' : '';

        $this->amount = $sign.$integer.($fraction !== '' ? '.'.$fraction : '');
        $this->currency = $currency;
    }

    public function isNegative(): bool
    {
        return str_starts_with($this->amount, '-');
    }

    public function isZero(): bool
    {
        return trim(str_replace(['-', '.'], '', $this->amount), '0') === '';
    }

    /** Same currency and the same value, regardless of trailing zeros (1.5 == 1.50). */
    public function equals(self $other): bool
    {
        return $this->currency === $other->currency
            && self::withoutTrailingZeros($this->amount) === self::withoutTrailingZeros($other->amount);
    }

    public function __toString(): string
    {
        return $this->amount.' '.$this->currency;
    }

    private static function withoutTrailingZeros(string $amount): string
    {
        return str_contains($amount, '.') ? rtrim(rtrim($amount, '0'), '.') : $amount;
    }
}
