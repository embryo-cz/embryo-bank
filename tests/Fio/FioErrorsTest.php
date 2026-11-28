<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Fio;

use Embryo\Bank\Exception\BadRequest;
use Embryo\Bank\Exception\BankUnavailable;
use Embryo\Bank\Exception\HistoryLocked;
use Embryo\Bank\Exception\InvalidToken;
use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Exception\TooManyItems;
use Embryo\Bank\Fio\FioErrors;
use Embryo\Bank\Token;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FioErrorsTest extends TestCase
{
    private const RAW = 'aGEMQB9Idh35fh1g51h3ekkQwyGlQaGEMQB9Idh35fh1g51h3ekkQwyGlQ1a2B3c';

    /**
     * @param  class-string  $class
     */
    #[DataProvider('statuses')]
    public function test_each_documented_status_maps_to_its_exception(int $status, string $class, bool $retryable, bool $needsUser): void
    {
        $e = FioErrors::fromHttpStatus($status, '', new Token(self::RAW));

        $this->assertInstanceOf($class, $e);
        $this->assertSame($status, $e->httpStatus);
        $this->assertSame($retryable, $e->isRetryable());
        $this->assertSame($needsUser, $e->needsUserAction());
    }

    public static function statuses(): array
    {
        return [
            '409 – faster than 30 s' => [409, RateLimited::class, true, false],
            '500 – bad token (Fio quirk)' => [500, InvalidToken::class, false, true],
            '422 – history locked' => [422, HistoryLocked::class, false, true],
            '413 – over 50 000 movements' => [413, TooManyItems::class, false, false],
            '404 – malformed URL' => [404, BadRequest::class, false, false],
            '400 – other client error' => [400, BadRequest::class, false, false],
            '502 – gateway' => [502, BankUnavailable::class, true, false],
            '503 – maintenance' => [503, BankUnavailable::class, true, false],
        ];
    }

    public function test_rate_limit_says_how_long_to_wait(): void
    {
        $this->assertSame(30, FioErrors::fromHttpStatus(409, '', new Token(self::RAW))->retryAfterSeconds());
    }

    public function test_the_message_carries_a_short_clean_excerpt_without_the_token(): void
    {
        $body = "<html><body>\n<h1>Chyba</h1>\n<p>Token ".self::RAW.' neexistuje</p></body></html>';

        $message = FioErrors::fromHttpStatus(500, $body, new Token(self::RAW))->getMessage();

        $this->assertStringNotContainsString(self::RAW, $message);
        $this->assertStringContainsString('Bank says: Chyba Token …2B3c neexistuje', $message);
        $this->assertStringNotContainsString('<', $message);
    }

    public function test_a_huge_body_is_cut_short(): void
    {
        $message = FioErrors::fromHttpStatus(503, str_repeat('výpadek ', 1000), new Token(self::RAW))->getMessage();

        $this->assertLessThan(450, mb_strlen($message));
        $this->assertStringEndsWith('…', $message);
    }
}
