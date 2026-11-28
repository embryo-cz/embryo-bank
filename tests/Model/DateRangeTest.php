<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Model;

use DateTimeImmutable;
use DateTimeZone;
use Embryo\Bank\Model\DateRange;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class DateRangeTest extends TestCase
{
    public function test_it_is_built_from_strings_and_counts_both_ends(): void
    {
        $range = DateRange::fromStrings('2026-09-01', '2026-09-30');

        $this->assertSame('2026-09-01', $range->from->format('Y-m-d'));
        $this->assertSame('2026-09-30', $range->to->format('Y-m-d'));
        $this->assertSame(30, $range->days());
        $this->assertSame(1, DateRange::fromStrings('2026-09-01', '2026-09-01')->days());
    }

    public function test_it_rejects_a_reversed_range(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DateRange::fromStrings('2026-09-30', '2026-09-01');
    }

    public function test_it_rejects_impossible_dates(): void
    {
        $this->expectException(InvalidArgumentException::class);
        DateRange::fromStrings('2026-02-30', '2026-03-01');
    }

    public function test_it_keeps_the_callers_calendar_day_in_prague_time(): void
    {
        // 23:30 in New York on 1 Oct is already 2 Oct in Prague – but the
        // caller meant "1 Oct", so 1 Oct it stays.
        $evening = new DateTimeImmutable('2026-10-01 23:30', new DateTimeZone('America/New_York'));
        $range = new DateRange($evening, $evening);

        $this->assertSame('2026-10-01', $range->from->format('Y-m-d'));
        $this->assertSame('Europe/Prague', $range->from->getTimezone()->getName());
        $this->assertSame('00:00', $range->from->format('H:i'));
    }

    public function test_last_days_ends_today_inclusive(): void
    {
        $range = DateRange::lastDays(10, new DateTimeImmutable('2026-10-14'));

        $this->assertSame('2026-10-05', $range->from->format('Y-m-d'));
        $this->assertSame('2026-10-14', $range->to->format('Y-m-d'));
        $this->assertSame(10, $range->days());
    }

    public function test_split_covers_the_range_without_gaps_or_overlaps(): void
    {
        $chunks = DateRange::fromStrings('2026-01-01', '2026-03-31')->split(30);

        $this->assertSame(
            [['2026-01-01', '2026-01-30'], ['2026-01-31', '2026-03-01'], ['2026-03-02', '2026-03-31']],
            array_map(fn (DateRange $r) => [$r->from->format('Y-m-d'), $r->to->format('Y-m-d')], $chunks),
        );
    }

    public function test_split_of_a_short_range_is_the_range_itself(): void
    {
        $chunks = DateRange::fromStrings('2026-10-01', '2026-10-05')->split(30);

        $this->assertCount(1, $chunks);
        $this->assertSame(5, $chunks[0]->days());
    }

    public function test_split_across_daylight_saving_change_keeps_whole_days(): void
    {
        // Prague switches to winter time on 25 Oct 2026.
        $chunks = DateRange::fromStrings('2026-10-24', '2026-10-27')->split(1);

        $this->assertSame(
            ['2026-10-24', '2026-10-25', '2026-10-26', '2026-10-27'],
            array_map(fn (DateRange $r) => $r->from->format('Y-m-d'), $chunks),
        );
    }
}
