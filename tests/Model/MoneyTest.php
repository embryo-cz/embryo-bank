<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Model;

use Embryo\Bank\Model\Money;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    #[DataProvider('canonicalAmounts')]
    public function test_it_canonicalizes_the_amount(string $input, string $expected): void
    {
        $this->assertSame($expected, (new Money($input, 'CZK'))->amount);
    }

    public static function canonicalAmounts(): array
    {
        return [
            'plain' => ['12225.25', '12225.25'],
            'negative' => ['-15.00', '-15.00'],
            'explicit plus' => ['+7.76', '7.76'],
            'leading zeros' => ['007.50', '7.50'],
            'integer' => ['100', '100'],
            'negative zero' => ['-0.00', '0.00'],
            'many decimals kept exactly' => ['0.1234567890123', '0.1234567890123'],
            'huge amount kept exactly' => ['123456789012345678.99', '123456789012345678.99'],
        ];
    }

    #[DataProvider('invalidAmounts')]
    public function test_it_rejects_anything_but_a_dot_decimal(string $input): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money($input, 'CZK');
    }

    public static function invalidAmounts(): array
    {
        return [
            'comma' => ['12,50'],
            'empty' => [''],
            'thousands separator' => ['1 000.00'],
            'exponent' => ['1e3'],
            'trailing dot' => ['12.'],
            'text' => ['abc'],
        ];
    }

    public function test_it_requires_an_iso_currency_code(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Money('1.00', 'czk');
    }

    public function test_sign_and_zero(): void
    {
        $this->assertTrue((new Money('-1.00', 'CZK'))->isNegative());
        $this->assertFalse((new Money('1.00', 'CZK'))->isNegative());
        $this->assertTrue((new Money('0.00', 'CZK'))->isZero());
        $this->assertFalse((new Money('0.01', 'CZK'))->isZero());
    }

    public function test_equality_ignores_trailing_zeros_but_not_currency(): void
    {
        $this->assertTrue((new Money('1.5', 'EUR'))->equals(new Money('1.50', 'EUR')));
        $this->assertTrue((new Money('100', 'EUR'))->equals(new Money('100.00', 'EUR')));
        $this->assertFalse((new Money('1.50', 'EUR'))->equals(new Money('1.50', 'CZK')));
        $this->assertFalse((new Money('1.50', 'EUR'))->equals(new Money('-1.50', 'EUR')));
        $this->assertFalse((new Money('10', 'EUR'))->equals(new Money('1', 'EUR')));
    }

    public function test_it_prints_amount_and_currency(): void
    {
        $this->assertSame('-15.00 CZK', (string) new Money('-15.00', 'CZK'));
    }
}
