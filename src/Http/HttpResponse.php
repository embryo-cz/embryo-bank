<?php

declare(strict_types=1);

namespace Embryo\Bank\Http;

/**
 * The bank's answer, whatever its status. Deciding what a status means is
 * up to the bank adapter (Fio's 500 is not a server failure).
 */
final readonly class HttpResponse
{
    public function __construct(
        public int $status,
        public string $body,
        public ?string $contentType = null,
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }
}
