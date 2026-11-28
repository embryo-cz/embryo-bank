<?php

declare(strict_types=1);

namespace Embryo\Bank\Throttle;

use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Token;

/**
 * Keeps requests for one token far enough apart for the bank (Fio: one
 * request per 30 s, reads and writes together) – across processes too,
 * since a scheduled download and a user's action may run at once.
 */
interface Throttle
{
    /**
     * Runs $request once it is this token's turn.
     *
     * @template T
     *
     * @param  callable(): T  $request
     * @return T
     *
     * @throws RateLimited when the turn won't come soon enough (another
     *                     request for the token is in progress)
     */
    public function run(Token $token, callable $request): mixed;
}
