<?php

declare(strict_types=1);

namespace Embryo\Bank;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * A bank API token, wrapped so it can't leak by accident.
 *
 * Anyone holding a token can read the account (and with a payment token,
 * submit orders for authorization), so it must never end up in a log, an
 * exception message, a var_dump or a stack trace. Printing this object
 * shows only the last four characters; the raw value is available solely
 * through reveal(), which only the code building the bank request calls.
 */
final class Token
{
    private readonly string $value;

    public function __construct(#[SensitiveParameter] string $value)
    {
        $value = trim($value);

        if (preg_match('/^[A-Za-z0-9]{16,}$/', $value) !== 1) {
            throw new InvalidArgumentException('Invalid bank token: expected at least 16 letters or digits.');
        }

        $this->value = $value;
    }

    public function reveal(): string
    {
        return $this->value;
    }

    /** "…a1B2" – enough to tell tokens apart, useless to an attacker. */
    public function masked(): string
    {
        return '…'.substr($this->value, -4);
    }

    /** Replaces every occurrence of this token in $text with its masked form. */
    public function maskIn(string $text): string
    {
        return str_replace($this->value, $this->masked(), $text);
    }

    public function __toString(): string
    {
        return $this->masked();
    }

    public function __debugInfo(): array
    {
        return ['token' => $this->masked()];
    }

    public function __serialize(): array
    {
        throw new \LogicException('A bank token must not be serialized.');
    }
}
