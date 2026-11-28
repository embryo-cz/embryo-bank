<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

use Embryo\Bank\Model\ImportResult;

/**
 * The bank refused the batch of payment orders (status error or fatal, a
 * syntax error, an empty file): none of its orders was accepted. Sending
 * it again unchanged would fail the same way - $result says what to fix.
 */
final class PaymentRejected extends BankException
{
    public function __construct(string $message, public readonly ?ImportResult $result = null, ?int $httpStatus = null)
    {
        parent::__construct($message, $httpStatus);
    }

    public function isRetryable(): bool
    {
        return false;
    }

    public function needsUserAction(): bool
    {
        return true;
    }
}
