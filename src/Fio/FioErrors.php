<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use Embryo\Bank\Exception\BadRequest;
use Embryo\Bank\Exception\BankException;
use Embryo\Bank\Exception\BankUnavailable;
use Embryo\Bank\Exception\HistoryLocked;
use Embryo\Bank\Exception\InvalidToken;
use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Exception\TooManyItems;
use Embryo\Bank\Token;

/**
 * Translates Fio's HTTP error statuses into the library's exceptions.
 *
 * Source: "Známé chybové stavy" in the Fio API documentation (v1.9).
 * Fio's mapping is not the usual HTTP one – most notably 500 means a
 * non-existent or inactive token, not a server failure.
 */
final class FioErrors
{
    private const BODY_EXCERPT_LENGTH = 300;

    public static function fromHttpStatus(int $status, string $body, Token $token): BankException
    {
        $detail = self::excerpt($body, $token);
        $suffix = $detail !== '' ? " Bank says: {$detail}" : '';

        return match (true) {
            $status === 409 => new RateLimited("Fio refused the request: less than 30 seconds since the previous one for token {$token}.{$suffix}", $status),
            $status === 500 => new InvalidToken("Fio rejected token {$token} as non-existent or inactive.{$suffix}", $status),
            $status === 422 => new HistoryLocked("Fio refused data older than 90 days for token {$token}: the full history must be unlocked in internet banking first.{$suffix}", $status),
            $status === 413 => new TooManyItems("Fio refused the request: more than 50 000 movements. Use a shorter period.{$suffix}", $status),
            $status >= 500 => new BankUnavailable("Fio answered with HTTP {$status}.{$suffix}", $status),
            default => new BadRequest("Fio could not process the request (HTTP {$status}).{$suffix}", $status),
        };
    }

    /**
     * A short, single-line, token-free excerpt of an error body (Fio sends
     * HTML or XML) – enough to diagnose, too short to flood a log.
     */
    private static function excerpt(string $body, Token $token): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
        $text = $token->maskIn($text);

        if (mb_strlen($text) > self::BODY_EXCERPT_LENGTH) {
            $text = mb_substr($text, 0, self::BODY_EXCERPT_LENGTH).'…';
        }

        return $text;
    }
}
