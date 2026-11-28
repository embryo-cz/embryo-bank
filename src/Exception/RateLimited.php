<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * Too many requests for one token: the bank allows one per 30 seconds
 * (Fio answers 409). Wait and repeat.
 */
final class RateLimited extends BankException
{
    public function isRetryable(): bool
    {
        return true;
    }

    public function retryAfterSeconds(): ?int
    {
        return 30;
    }
}
