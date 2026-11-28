<?php

declare(strict_types=1);

namespace Embryo\Bank\Http;

use Embryo\Bank\Exception\BankUnavailable;

/**
 * Sends a request and returns the response – any HTTP status included.
 *
 * Behind an interface so tests (and other applications) can swap in a
 * fake without touching the network.
 */
interface Transport
{
    /**
     * @throws BankUnavailable when no response arrived at all (network,
     *                         timeout, TLS); its mayHaveReachedBank says whether the request
     *                         could have been delivered anyway
     */
    public function send(HttpRequest $request): HttpResponse;
}
