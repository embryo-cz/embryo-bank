<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

use InvalidArgumentException;

/**
 * Identifies one official account statement: its year and its number
 * within that year (Fio numbers statements from 1 each year).
 */
final readonly class StatementId
{
    public function __construct(
        public int $year,
        public int $number,
    ) {
        if ($year < 1990 || $year > 2999) {
            throw new InvalidArgumentException("Invalid statement year {$year}.");
        }

        if ($number < 1) {
            throw new InvalidArgumentException("Invalid statement number {$number}: numbering starts at 1.");
        }
    }

    public function equals(self $other): bool
    {
        return $this->year === $other->year && $this->number === $other->number;
    }

    public function __toString(): string
    {
        return $this->number.'/'.$this->year;
    }
}
