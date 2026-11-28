<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * The bank rejected the token: it does not exist, expired or was revoked
 * (Fio answers 500 for this). Retrying will not help – someone has to
 * issue a new token in internet banking.
 */
final class InvalidToken extends BankException
{
    public function isRetryable(): bool
    {
        return false;
    }

    public function needsUserAction(): bool
    {
        return true;
    }
}
