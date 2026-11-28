<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Support;

use Embryo\Bank\Http\HttpRequest;
use Embryo\Bank\Http\HttpResponse;
use Embryo\Bank\Http\Transport;
use LogicException;
use Throwable;

/**
 * Answers requests from a queue of prepared responses (or exceptions)
 * and remembers what was asked – no network.
 */
final class FakeTransport implements Transport
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @var list<HttpResponse|Throwable> */
    private array $queue = [];

    public function willReturn(HttpResponse|Throwable ...$responses): self
    {
        array_push($this->queue, ...$responses);

        return $this;
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $next = array_shift($this->queue) ?? throw new LogicException('FakeTransport has no response left for '.$request->maskedUrl());

        if ($next instanceof Throwable) {
            throw $next;
        }

        return $next;
    }

    /** @return list<string> URLs asked for, token masked */
    public function maskedUrls(): array
    {
        return array_map(fn (HttpRequest $r) => $r->maskedUrl(), $this->requests);
    }
}
