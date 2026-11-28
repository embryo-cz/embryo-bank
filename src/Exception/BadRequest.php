<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * The bank could not understand the request (Fio: 404, or another 4xx).
 * A bug on our side, not something a retry or a user can fix.
 */
final class BadRequest extends BankException
{
    public function isRetryable(): bool
    {
        return false;
    }
}
