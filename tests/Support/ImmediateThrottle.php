<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Support;

use Embryo\Bank\Throttle\Throttle;
use Embryo\Bank\Token;

/** Runs every request at once and counts them. */
final class ImmediateThrottle implements Throttle
{
    public int $runs = 0;

    public function run(Token $token, callable $request): mixed
    {
        $this->runs++;

        return $request();
    }
}
