<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Http;

use Embryo\Bank\Exception\BankUnavailable;
use Embryo\Bank\Http\CurlTransport;
use Embryo\Bank\Http\HttpRequest;
use Embryo\Bank\Http\HttpResponse;
use Embryo\Bank\Token;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    private const RAW = 'aGEMQB9Idh35fh1g51h3ekkQwyGlQaGEMQB9Idh35fh1g51h3ekkQwyGlQ1a2B3c';

    public function test_requests_must_use_https(): void
    {
        $this->expectException(InvalidArgumentException::class);

        HttpRequest::get('http://fioapi.fio.cz/v1/rest/last/'.self::RAW.'/transactions.xml', new Token(self::RAW));
    }

    public function test_a_printed_request_shows_no_token(): void
    {
        $token = new Token(self::RAW);
        $request = HttpRequest::postMultipart('https://fioapi.fio.cz/v1/rest/import/', $token, ['token' => self::RAW, 'type' => 'xml']);

        $printed = print_r($request, true);

        $this->assertStringNotContainsString(self::RAW, $printed);
        $this->assertStringContainsString('…2B3c', $printed);
        $this->assertStringNotContainsString(self::RAW, HttpRequest::get('https://x.test/'.self::RAW, $token)->maskedUrl());
    }

    public function test_response_success_is_2xx(): void
    {
        $this->assertTrue((new HttpResponse(200, ''))->isSuccessful());
        $this->assertFalse((new HttpResponse(409, ''))->isSuccessful());
        $this->assertFalse((new HttpResponse(500, ''))->isSuccessful());
    }

    public function test_nothing_reached_the_bank_before_the_tls_handshake(): void
    {
        $this->assertFalse(CurlTransport::mayHaveReachedBank(0));
        $this->assertTrue(CurlTransport::mayHaveReachedBank(152_000));
        // Unknown means we can't prove it didn't – assume it did.
        $this->assertTrue(CurlTransport::mayHaveReachedBank(false));
    }

    public function test_a_refused_connection_is_unavailable_and_provably_not_delivered(): void
    {
        // Port 1 on localhost: nothing listens there, the connection is refused.
        $request = HttpRequest::get('https://127.0.0.1:1/v1/rest/last/'.self::RAW.'/transactions.xml', new Token(self::RAW));

        try {
            (new CurlTransport(connectTimeoutSeconds: 5, timeoutSeconds: 5))->send($request);
            $this->fail('A refused connection must throw.');
        } catch (BankUnavailable $e) {
            $this->assertFalse($e->mayHaveReachedBank);
            $this->assertTrue($e->isRetryable());
            $this->assertStringNotContainsString(self::RAW, $e->getMessage());
            $this->assertStringContainsString('…2B3c', $e->getMessage());
        }
    }

    public function test_bank_unavailable_assumes_delivery_unless_told_otherwise(): void
    {
        $this->assertTrue((new BankUnavailable('timeout'))->mayHaveReachedBank);
    }

    public function test_it_rejects_a_missing_ca_bundle_and_nonsense_timeouts(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CurlTransport(caBundle: __DIR__.'/does-not-exist.pem');
    }

    public function test_total_timeout_cannot_be_shorter_than_connect_timeout(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new CurlTransport(connectTimeoutSeconds: 10, timeoutSeconds: 5);
    }
}
