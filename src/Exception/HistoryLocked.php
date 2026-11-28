<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * Data older than 90 days was requested without unlocking the full
 * history in internet banking first (Fio answers 422). The unlock lasts
 * only 10 minutes.
 */
final class HistoryLocked extends BankException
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
