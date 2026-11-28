<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Throttle;

use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Throttle\FileThrottle;
use Embryo\Bank\Token;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FileThrottleTest extends TestCase
{
    private const RAW = 'aGEMQB9Idh35fh1g51h3ekkQwyGlQaGEMQB9Idh35fh1g51h3ekkQwyGlQ1a2B3c';

    private string $directory;

    private float $clock = 1_000_000.0;

    /** @var list<float> */
    private array $sleeps = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'embryo-bank-test-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->directory.DIRECTORY_SEPARATOR.'*') ?: []);
        rmdir($this->directory);
    }

    public function test_the_first_request_runs_at_once_and_returns_its_result(): void
    {
        $this->assertSame('ok', $this->throttle()->run(new Token(self::RAW), fn () => 'ok'));
        $this->assertSame([], $this->sleeps);
    }

    public function test_a_request_too_soon_after_the_previous_waits_the_rest_of_the_interval(): void
    {
        $throttle = $this->throttle();
        $throttle->run(new Token(self::RAW), fn () => null);

        $this->clock += 12.5;
        $throttle->run(new Token(self::RAW), fn () => null);

        $this->assertEqualsWithDelta([17.5], $this->sleeps, 0.001);
    }

    public function test_after_the_interval_there_is_no_wait(): void
    {
        $throttle = $this->throttle();
        $throttle->run(new Token(self::RAW), fn () => null);

        $this->clock += 31;
        $throttle->run(new Token(self::RAW), fn () => null);

        $this->assertSame([], $this->sleeps);
    }

    public function test_the_interval_is_shared_between_processes_through_the_file(): void
    {
        $this->throttle()->run(new Token(self::RAW), fn () => null);

        // A fresh instance stands in for another PHP process.
        $this->clock += 5;
        $this->throttle()->run(new Token(self::RAW), fn () => null);

        $this->assertEqualsWithDelta([25.0], $this->sleeps, 0.001);
    }

    public function test_a_failed_request_still_counts(): void
    {
        $throttle = $this->throttle();

        try {
            $throttle->run(new Token(self::RAW), fn () => throw new RuntimeException('bank down'));
        } catch (RuntimeException) {
        }

        $this->clock += 1;
        $throttle->run(new Token(self::RAW), fn () => null);

        $this->assertEqualsWithDelta([29.0], $this->sleeps, 0.001);
    }

    public function test_different_tokens_do_not_wait_for_each_other(): void
    {
        $throttle = $this->throttle();
        $throttle->run(new Token(self::RAW), fn () => null);
        $throttle->run(new Token(str_repeat('b', 64)), fn () => null);

        $this->assertSame([], $this->sleeps);
    }

    public function test_a_request_in_progress_elsewhere_is_not_queued_behind(): void
    {
        $this->throttle()->run(new Token(self::RAW), fn () => null);
        $files = glob($this->directory.DIRECTORY_SEPARATOR.'*');
        $this->assertCount(1, $files);

        // Another process holds the lock right now.
        $other = fopen($files[0], 'c+');
        flock($other, LOCK_EX);

        try {
            $this->throttle()->run(new Token(self::RAW), fn () => $this->fail('Must not run while locked.'));
            $this->fail('Expected RateLimited.');
        } catch (RateLimited $e) {
            $this->assertStringNotContainsString(self::RAW, $e->getMessage());
        } finally {
            flock($other, LOCK_UN);
            fclose($other);
        }
    }

    public function test_the_lock_file_name_does_not_reveal_the_token(): void
    {
        $this->throttle()->run(new Token(self::RAW), fn () => null);

        $name = basename(glob($this->directory.DIRECTORY_SEPARATOR.'*')[0]);

        $this->assertStringNotContainsString(self::RAW, $name);
        $this->assertStringNotContainsString(substr(self::RAW, 0, 16), $name);
    }

    private function throttle(): FileThrottle
    {
        return new FileThrottle(
            $this->directory,
            30.0,
            fn (): float => $this->clock,
            function (float $seconds): void {
                $this->sleeps[] = $seconds;
                $this->clock += $seconds;
            },
        );
    }
}
