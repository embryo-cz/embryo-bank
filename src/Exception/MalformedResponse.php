<?php

declare(strict_types=1);

namespace Embryo\Bank\Exception;

/**
 * The bank answered, but with something we cannot read (not the expected
 * XML, missing elements, unparseable amounts). Usually a hiccup, so one
 * retry is worth it; if it persists, the format has changed.
 */
final class MalformedResponse extends BankException
{
    public function isRetryable(): bool
    {
        return true;
    }
}
