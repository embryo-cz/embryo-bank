<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/** What the bank says about one order of a batch (or the batch as a whole). */
final readonly class OrderMessage
{
    public function __construct(
        public ImportStatus $status,
        public int $code,
        public string $text,
    ) {}
}
