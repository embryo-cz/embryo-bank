<?php

declare(strict_types=1);

namespace Embryo\Bank\Validation;

use InvalidArgumentException;

/**
 * An International Bank Account Number (ISO 13616), checked by its
 * mod-97 check digits and, for the countries listed, its exact length.
 */
final readonly class Iban
{
    /** Lengths of the countries we are likely to pay to; others get the generic 15–34 check. */
    private const LENGTHS = [
        'AT' => 20, 'BE' => 16, 'CH' => 21, 'CZ' => 24, 'DE' => 22, 'DK' => 18, 'ES' => 24, 'FI' => 18,
        'FR' => 27, 'GB' => 22, 'HR' => 21, 'HU' => 28, 'IE' => 22, 'IT' => 27, 'LU' => 20, 'NL' => 18,
        'NO' => 15, 'PL' => 28, 'PT' => 25, 'RO' => 24, 'SE' => 24, 'SI' => 19, 'SK' => 24, 'UA' => 29,
    ];

    /** Electronic form: upper case, no spaces. */
    public string $value;

    public function __construct(string $iban)
    {
        $iban = strtoupper(preg_replace('/\s+/', '', $iban) ?? '');

        if (preg_match('/^[A-Z]{2}\d{2}[A-Z0-9]{11,30}$/', $iban) !== 1) {
            throw new InvalidArgumentException("Invalid IBAN \"{$iban}\": wrong format.");
        }

        $expected = self::LENGTHS[substr($iban, 0, 2)] ?? null;
        if ($expected !== null && strlen($iban) !== $expected) {
            throw new InvalidArgumentException("Invalid IBAN \"{$iban}\": ".substr($iban, 0, 2)." IBANs have {$expected} characters.");
        }

        if (self::mod97(substr($iban, 4).substr($iban, 0, 4)) !== 1) {
            throw new InvalidArgumentException("Invalid IBAN \"{$iban}\": check digits do not match.");
        }

        $this->value = $iban;
    }

    public static function isValid(string $iban): bool
    {
        try {
            new self($iban);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Computes the check digits for a country's basic bank account number. */
    public static function fromCountryAndBban(string $country, string $bban): self
    {
        $check = 98 - self::mod97($bban.$country.'00');

        return new self($country.str_pad((string) $check, 2, '0', STR_PAD_LEFT).$bban);
    }

    public function country(): string
    {
        return substr($this->value, 0, 2);
    }

    /** Printed form in groups of four: "CZ65 0800 0000 1920 0014 5399". */
    public function formatted(): string
    {
        return trim(chunk_split($this->value, 4, ' '));
    }

    public function __toString(): string
    {
        return $this->value;
    }

    /** Letters become 10–35; the remainder is computed in chunks to stay within int range. */
    private static function mod97(string $alphanumeric): int
    {
        $digits = '';
        foreach (str_split($alphanumeric) as $char) {
            $digits .= ctype_alpha($char) ? (string) (ord($char) - 55) : $char;
        }

        $remainder = 0;
        foreach (str_split($digits, 7) as $chunk) {
            $remainder = (int) ($remainder.$chunk) % 97;
        }

        return $remainder;
    }
}
