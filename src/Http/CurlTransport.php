<?php

declare(strict_types=1);

namespace Embryo\Bank\Http;

use CURLStringFile;
use Embryo\Bank\Exception\BankUnavailable;
use InvalidArgumentException;

/**
 * Transport over PHP's cURL extension – no third-party HTTP library.
 *
 * Deliberately strict: HTTPS only (also for redirects, which are not
 * followed anyway), certificate and host name always verified, bounded
 * timeouts so a hanging bank can't block a scheduled job forever.
 */
final class CurlTransport implements Transport
{
    public const USER_AGENT = 'embryo-bank/0.1';

    /**
     * @param  ?string  $caBundle  path to a CA bundle (PEM) if the system's is
     *                             missing or outdated – never a reason to switch verification off
     */
    public function __construct(
        private readonly int $connectTimeoutSeconds = 10,
        private readonly int $timeoutSeconds = 60,
        private readonly ?string $caBundle = null,
    ) {
        if ($connectTimeoutSeconds < 1 || $timeoutSeconds < $connectTimeoutSeconds) {
            throw new InvalidArgumentException('Timeouts must be positive and the total at least the connect timeout.');
        }

        if ($caBundle !== null && ! is_readable($caBundle)) {
            throw new InvalidArgumentException("CA bundle {$caBundle} is not readable.");
        }
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $handle = curl_init();

        $options = [
            CURLOPT_URL => $request->url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER => false,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_CONNECTTIMEOUT => $this->connectTimeoutSeconds,
            CURLOPT_TIMEOUT => $this->timeoutSeconds,
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_ENCODING => '',
        ];

        if ($this->caBundle !== null) {
            $options[CURLOPT_CAINFO] = $this->caBundle;
        }

        if ($request->method === 'POST') {
            $parts = $request->fields;
            foreach ($request->files as $name => $file) {
                $parts[$name] = new CURLStringFile($file->content, $file->filename, $file->contentType);
            }
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $parts;
        }

        curl_setopt_array($handle, $options);

        $body = curl_exec($handle);
        $errno = curl_errno($handle);

        if ($body === false || $errno !== 0) {
            throw new BankUnavailable(
                sprintf('No answer from %s: %s (cURL error %d).', $request->maskedUrl(), $request->token->maskIn(curl_error($handle)), $errno),
                mayHaveReachedBank: self::mayHaveReachedBank(curl_getinfo($handle, CURLINFO_APPCONNECT_TIME_T)),
            );
        }

        $contentType = curl_getinfo($handle, CURLINFO_CONTENT_TYPE);

        return new HttpResponse(
            (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            (string) $body,
            is_string($contentType) ? $contentType : null,
        );
    }

    /**
     * Over HTTPS nothing reaches the bank's application before the TLS
     * handshake completes – so a failure before that point (DNS, refused
     * connection, connect timeout, bad certificate) provably sent nothing.
     * After it, the request may have been received even if the answer
     * never arrived.
     *
     * @param  int|false  $tlsHandshakeMicroseconds  CURLINFO_APPCONNECT_TIME_T (0 = handshake not completed)
     */
    public static function mayHaveReachedBank(int|false $tlsHandshakeMicroseconds): bool
    {
        return $tlsHandshakeMicroseconds === false || $tlsHandshakeMicroseconds > 0;
    }
}
