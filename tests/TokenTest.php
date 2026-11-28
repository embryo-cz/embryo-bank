<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests;

use Embryo\Bank\Token;
use Exception;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class TokenTest extends TestCase
{
    private const RAW = 'aGEMQB9Idh35fh1g51h3ekkQwyGlQaGEMQB9Idh35fh1g51h3ekkQwyGlQ1a2B3c';

    public function test_it_reveals_the_raw_value_only_on_request(): void
    {
        $this->assertSame(self::RAW, (new Token(' '.self::RAW."\n"))->reveal());
    }

    public function test_printing_shows_only_the_last_four_characters(): void
    {
        $token = new Token(self::RAW);

        $this->assertSame('…2B3c', (string) $token);
        $this->assertSame('…2B3c', $token->masked());
        $this->assertStringNotContainsString(self::RAW, print_r($token, true));
        $this->assertStringNotContainsString(self::RAW, $this->dump($token));
    }

    public function test_it_masks_itself_inside_any_text(): void
    {
        $token = new Token(self::RAW);
        $url = 'https://fioapi.fio.cz/v1/rest/periods/'.self::RAW.'/2026-10-01/2026-10-14/transactions.xml';

        $this->assertSame('https://fioapi.fio.cz/v1/rest/periods/…2B3c/2026-10-01/2026-10-14/transactions.xml', $token->maskIn($url));
    }

    public function test_it_never_appears_in_a_stack_trace(): void
    {
        $raise = function (Token $token): never {
            throw new Exception('boom');
        };

        try {
            $raise(new Token(self::RAW));
        } catch (Exception $e) {
            $this->assertStringNotContainsString(self::RAW, $e->getTraceAsString());
            $this->assertStringNotContainsString(self::RAW, print_r($e->getTrace(), true));
        }
    }

    public function test_the_constructor_argument_is_hidden_from_traces(): void
    {
        try {
            new Token('Zq9TooShortSec');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('Zq9TooShortSec', $e->getMessage());
            $this->assertStringNotContainsString('Zq9TooShortSec', print_r($e->getTrace(), true));

            return;
        }

        $this->fail('A too short token must be rejected.');
    }

    public function test_it_refuses_to_be_serialized(): void
    {
        $this->expectException(LogicException::class);

        serialize(new Token(self::RAW));
    }

    private function dump(Token $token): string
    {
        ob_start();
        var_dump($token);

        return (string) ob_get_clean();
    }
}
