<?php

declare(strict_types=1);

namespace Embryo\Bank\Throttle;

use Closure;
use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Token;
use InvalidArgumentException;
use RuntimeException;

/**
 * Throttle shared between processes through a lock file per token.
 *
 * Works on shared hosting (no Redis, no daemon): an exclusive flock()
 * makes concurrent requests for one token queue up, and the file holds
 * the time the last request finished. The file is named after a hash of
 * the token, never the token itself.
 *
 * If the previous request was less than the interval ago, this waits the
 * rest (at most the interval) instead of failing – a background job then
 * simply finishes. If another process holds the lock right now, it does
 * not wait in line behind it and throws RateLimited instead.
 */
final class FileThrottle implements Throttle
{
    private readonly Closure $now;

    private readonly Closure $sleep;

    /**
     * @param  ?Closure(): float  $now  current Unix time in seconds (tests)
     * @param  ?Closure(float): void  $sleep  waits the given seconds (tests)
     */
    public function __construct(
        private readonly string $directory,
        private readonly float $intervalSeconds = 30.0,
        ?Closure $now = null,
        ?Closure $sleep = null,
    ) {
        if (! is_dir($directory) || ! is_writable($directory)) {
            throw new InvalidArgumentException("Throttle directory {$directory} must exist and be writable.");
        }

        $this->now = $now ?? static fn (): float => microtime(true);
        $this->sleep = $sleep ?? static function (float $seconds): void {
            usleep((int) ceil($seconds * 1_000_000));
        };
    }

    public function run(Token $token, callable $request): mixed
    {
        $path = $this->directory.DIRECTORY_SEPARATOR.'embryo-bank-'.hash('sha256', $token->reveal()).'.lock';
        $file = fopen($path, 'c+');

        if ($file === false) {
            throw new RuntimeException("Cannot open throttle file {$path}.");
        }

        try {
            if (! flock($file, LOCK_EX | LOCK_NB)) {
                throw new RateLimited("Another request for token {$token} is in progress.");
            }

            $wait = $this->lastRequestAt($file) + $this->intervalSeconds - ($this->now)();
            if ($wait > 0) {
                ($this->sleep)(min($wait, $this->intervalSeconds));
            }

            try {
                return $request();
            } finally {
                // Recorded even when the request failed: the bank may have
                // counted it all the same.
                $this->recordRequestAt($file, ($this->now)());
            }
        } finally {
            flock($file, LOCK_UN);
            fclose($file);
        }
    }

    /** @param resource $file */
    private function lastRequestAt($file): float
    {
        rewind($file);
        $content = trim((string) stream_get_contents($file));

        return is_numeric($content) ? (float) $content : 0.0;
    }

    /** @param resource $file */
    private function recordRequestAt($file, float $time): void
    {
        ftruncate($file, 0);
        rewind($file);
        fwrite($file, sprintf('%.6F', $time));
        fflush($file);
    }
}
