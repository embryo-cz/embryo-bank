<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * An inclusive range of whole days (bank movements are dated, not timed).
 *
 * Both ends are normalized to midnight in Europe/Prague, the banks' own
 * time zone, so "1. 10." means the same day wherever the caller runs.
 */
final readonly class DateRange
{
    public const TIME_ZONE = 'Europe/Prague';

    public DateTimeImmutable $from;

    public DateTimeImmutable $to;

    public function __construct(DateTimeImmutable $from, DateTimeImmutable $to)
    {
        $from = self::toDay($from);
        $to = self::toDay($to);

        if ($from > $to) {
            throw new InvalidArgumentException("Invalid date range: {$from->format('Y-m-d')} is after {$to->format('Y-m-d')}.");
        }

        $this->from = $from;
        $this->to = $to;
    }

    /** From two "YYYY-MM-DD" strings. */
    public static function fromStrings(string $from, string $to): self
    {
        return new self(self::parseDay($from), self::parseDay($to));
    }

    /** The last $days days up to and including $today (default: today). */
    public static function lastDays(int $days, ?DateTimeImmutable $today = null): self
    {
        if ($days < 1) {
            throw new InvalidArgumentException('A range must cover at least one day.');
        }

        $to = self::toDay($today ?? new DateTimeImmutable('now', new DateTimeZone(self::TIME_ZONE)));

        return new self($to->modify('-'.($days - 1).' days'), $to);
    }

    /** Number of days in the range, both ends included. */
    public function days(): int
    {
        return $this->from->diff($this->to)->days + 1;
    }

    /**
     * Consecutive ranges of at most $maxDays days covering this one, oldest
     * first. Lets a caller stay under a bank's per-request limits.
     *
     * @return list<self>
     */
    public function split(int $maxDays): array
    {
        if ($maxDays < 1) {
            throw new InvalidArgumentException('A chunk must cover at least one day.');
        }

        $chunks = [];
        $start = $this->from;

        while ($start <= $this->to) {
            $end = $start->modify('+'.($maxDays - 1).' days');
            $end = $end > $this->to ? $this->to : $end;
            $chunks[] = new self($start, $end);
            $start = $end->modify('+1 day');
        }

        return $chunks;
    }

    private static function toDay(DateTimeImmutable $date): DateTimeImmutable
    {
        // Take the calendar date as the caller sees it, then pin it to Prague.
        return new DateTimeImmutable($date->format('Y-m-d'), new DateTimeZone(self::TIME_ZONE));
    }

    private static function parseDay(string $day): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone(self::TIME_ZONE));

        if ($date === false || $date->format('Y-m-d') !== $day) {
            throw new InvalidArgumentException("Invalid date \"{$day}\": expected YYYY-MM-DD.");
        }

        return $date;
    }
}
