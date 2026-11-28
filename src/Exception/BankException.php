<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

use RuntimeException;
use Throwable;

/**
 * Base of every error the library throws while talking to a bank.
 *
 * Each subclass answers the two questions a caller has to decide on:
 * is it worth trying again later (isRetryable), and does a person have
 * to do something first (needsUserAction) – e.g. issue a new token.
 *
 * Messages are in English and meant for logs; an application shows its
 * own text per exception class. They never contain the token.
 */
abstract class BankException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    abstract public function isRetryable(): bool;

    public function needsUserAction(): bool
    {
        return false;
    }

    /** How long to wait before the retry, if the bank dictates it. */
    public function retryAfterSeconds(): ?int
    {
        return null;
    }
}
