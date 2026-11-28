<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * The answer would be too large (Fio: over 50 000 movements, status 413).
 * Ask again for a shorter period.
 */
final class TooManyItems extends BankException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
