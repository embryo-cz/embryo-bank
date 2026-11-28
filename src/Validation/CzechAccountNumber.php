<?php

declare(strict_types=1);

namespace Embryo\Bank\Validation;

use InvalidArgumentException;

/**
 * A Czech domestic account number: optional prefix (up to 6 digits) and a
 * base number (2–10 digits), written "prefix-number", plus a 4-digit bank
 * code.
 *
 * Both parts carry the ČNB weighted mod-11 check (vyhláška 169/2011 Sb.),
 * which catches nearly every typo – a payment to a mistyped number is
 * refused here, before it ever reaches the bank.
 */
final readonly class CzechAccountNumber
{
    private const PREFIX_WEIGHTS = [10, 5, 8, 4, 2, 1];

    private const NUMBER_WEIGHTS = [6, 3, 7, 9, 10, 5, 8, 4, 2, 1];

    /** Without leading zeros; null when there is none. */
    public ?string $prefix;

    /** Without leading zeros. */
    public string $number;

    public string $bankCode;

    public function __construct(?string $prefix, string $number, string $bankCode)
    {
        $prefix = $prefix !== null && trim($prefix) !== '' ? trim($prefix) : null;
        $number = trim($number);
        $bankCode = trim($bankCode);

        if ($prefix !== null && (preg_match('/^\d{1,6}$/', $prefix) !== 1 || ! self::passesMod11($prefix, self::PREFIX_WEIGHTS))) {
            throw new InvalidArgumentException("Invalid account prefix \"{$prefix}\".");
        }

        if (preg_match('/^\d{2,10}$/', $number) !== 1 || ! self::passesMod11($number, self::NUMBER_WEIGHTS)) {
            throw new InvalidArgumentException("Invalid account number \"{$number}\".");
        }

        // The base number must have at least two non-zero digits (ČNB rule).
        if (strlen(str_replace('0', '', $number)) < 2) {
            throw new InvalidArgumentException("Invalid account number \"{$number}\": it needs at least two non-zero digits.");
        }

        if (preg_match('/^\d{4}$/', $bankCode) !== 1) {
            throw new InvalidArgumentException("Invalid bank code \"{$bankCode}\": expected 4 digits.");
        }

        $prefix = $prefix !== null ? ltrim($prefix, '0') : null;
        $this->prefix = $prefix !== '' ? $prefix : null;
        $this->number = ltrim($number, '0');
        $this->bankCode = $bankCode;
    }

    /** From "19-2000145399/0800", "2000145399/0800" or "2000145399" + a separate bank code. */
    public static function parse(string $account, ?string $bankCode = null): self
    {
        $account = preg_replace('/\s+/', '', $account) ?? '';

        if (preg_match('#^(?:(\d+)-)?(\d+)(?:/(\d+))?$#', $account, $m) !== 1) {
            throw new InvalidArgumentException("Invalid account \"{$account}\": expected [prefix-]number[/bank code].");
        }

        $code = ($m[3] ?? '') !== '' ? $m[3] : $bankCode;
        if ($code === null) {
            throw new InvalidArgumentException("Account \"{$account}\" has no bank code.");
        }

        return new self($m[1] !== '' ? $m[1] : null, $m[2], $code);
    }

    public static function isValid(string $account, ?string $bankCode = null): bool
    {
        try {
            self::parse($account, $bankCode);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** "19-2000145399" – the form banks and Fio's API use. */
    public function account(): string
    {
        return $this->prefix !== null ? $this->prefix.'-'.$this->number : $this->number;
    }

    /** "19-2000145399/0800" */
    public function __toString(): string
    {
        return $this->account().'/'.$this->bankCode;
    }

    /** The matching Czech IBAN: CZ + check digits + bank code + 6-digit prefix + 10-digit number. */
    public function toIban(): Iban
    {
        $bban = $this->bankCode.str_pad($this->prefix ?? '', 6, '0', STR_PAD_LEFT).str_pad($this->number, 10, '0', STR_PAD_LEFT);

        return Iban::fromCountryAndBban('CZ', $bban);
    }

    /** @param list<int> $weights */
    private static function passesMod11(string $digits, array $weights): bool
    {
        $digits = str_pad($digits, count($weights), '0', STR_PAD_LEFT);
        $sum = 0;
        foreach ($weights as $i => $weight) {
            $sum += (int) $digits[$i] * $weight;
        }

        return $sum % 11 === 0;
    }
}
