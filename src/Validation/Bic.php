<?php

declare(strict_types=1);

namespace Embryo\Bank\Validation;

/**
 * A bank identifier code (ISO 9362): 4 letters bank, 2 letters country,
 * 2 characters location, optional 3 characters branch – e.g. FIOBCZPPXXX.
 * Only the format can be checked; whether the bank exists cannot.
 */
final class Bic
{
    public static function isValid(string $bic): bool
    {
        return preg_match('/^[A-Z]{4}[A-Z]{2}[A-Z0-9]{2}(?:[A-Z0-9]{3})?$/', $bic) === 1;
    }
}
