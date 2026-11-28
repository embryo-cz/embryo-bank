<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

use Throwable;

/**
 * A batch of payment orders may or may not have reached the bank: the
 * connection failed after it was sent, or the answer could not be read.
 * Never send it again by itself - that could pay twice (doc/08 D6); a
 * person checks internet banking first.
 */
final class PaymentOutcomeUnknown extends BankException
{
    public function __construct(string $message, ?int $httpStatus = null, ?Throwable $previous = null)
    {
        parent::__construct($message, $httpStatus, $previous);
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
