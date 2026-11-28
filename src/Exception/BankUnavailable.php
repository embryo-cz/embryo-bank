<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

use Throwable;

/**
 * The bank did not answer properly: network failure, timeout, TLS error or
 * a server error that says nothing about our request. Try again later.
 *
 * $mayHaveReachedBank matters for requests that change something (payment
 * orders): false means the request provably never left – safe to repeat;
 * true means it may have been delivered and processed even though no
 * answer came back. Defaults to true, the cautious assumption.
 */
final class BankUnavailable extends BankException
{
    public function __construct(
        string $message,
        ?int $httpStatus = null,
        ?Throwable $previous = null,
        public readonly bool $mayHaveReachedBank = true,
    ) {
        parent::__construct($message, $httpStatus, $previous);
    }

    public function isRetryable(): bool
    {
        return true;
    }
}
