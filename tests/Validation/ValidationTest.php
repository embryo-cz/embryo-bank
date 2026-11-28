<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Validation;

use Embryo\Bank\Validation\Bic;
use Embryo\Bank\Validation\CzechAccountNumber;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidationTest extends TestCase
{
    public function test_it_parses_the_usual_written_forms(): void
    {
        $account = CzechAccountNumber::parse(' 19-2000145399 / 0800 ');

        $this->assertSame('19', $account->prefix);
        $this->assertSame('2000145399', $account->number);
        $this->assertSame('0800', $account->bankCode);
        $this->assertSame('19-2000145399', $account->account());
        $this->assertSame('19-2000145399/0800', (string) $account);

        $this->assertSame('2000145399/0800', (string) CzechAccountNumber::parse('2000145399', '0800'));
        $this->assertSame('19-2000145399/0800', (string) CzechAccountNumber::parse('000019-2000145399/0800'), 'Leading zeros are dropped.');
    }

    /** ČNB's own example account and its IBAN. */
    public function test_it_derives_the_czech_iban(): void
    {
        $iban = CzechAccountNumber::parse('19-2000145399/0800')->toIban();

        $this->assertSame('CZ6508000000192000145399', $iban->value);
        $this->assertSame('CZ65 0800 0000 1920 0014 5399', $iban->formatted());
        $this->assertSame('CZ', $iban->country());
    }

    #[DataProvider('invalidAccounts')]
    public function test_it_refuses_numbers_failing_the_mod11_check_or_format(string $account): void
    {
        $this->assertFalse(CzechAccountNumber::isValid($account));
    }

    public static function invalidAccounts(): array
    {
        return [
            'one digit typo' => ['19-2000145398/0800'],
            'bad prefix' => ['18-2000145399/0800'],
            // The legacy system stored numbers in a 32-bit int: anything
            // longer collapsed to 2147483647 – it must never pass as real.
            'legacy int overflow' => ['2147483647/2010'],
            'no bank code' => ['2000145399'],
            'three digit bank code' => ['2000145399/080'],
            'letters' => ['20001A5399/0800'],
            'too long' => ['12345678901/0800'],
            'single non-zero digit' => ['0000000010/0800'],
        ];
    }

    public function test_an_invalid_account_explains_itself(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid account number');

        CzechAccountNumber::parse('19-2000145398/0800');
    }

    #[DataProvider('validIbans')]
    public function test_valid_ibans(string $iban): void
    {
        $this->assertTrue(Iban::isValid($iban));
    }

    public static function validIbans(): array
    {
        return [
            'Czech, printed' => ['CZ65 0800 0000 1920 0014 5399'],
            'Austria (Fio docs)' => ['AT611904300234573201'],
            'Germany' => ['DE89370400440532013000'],
            'Pakistan (Fio docs)' => ['PK36SCBL0000001123456702'],
            'lower case' => ['de89370400440532013000'],
        ];
    }

    #[DataProvider('invalidIbans')]
    public function test_invalid_ibans(string $iban): void
    {
        $this->assertFalse(Iban::isValid($iban));
    }

    public static function invalidIbans(): array
    {
        return [
            'wrong check digits' => ['CZ6608000000192000145399'],
            'one digit typo' => ['DE89370400440532013001'],
            'wrong length for CZ' => ['CZ650800000019200014539'],
            'not an IBAN' => ['2000145399/0800'],
            'empty' => [''],
        ];
    }

    public function test_bic_format(): void
    {
        $this->assertTrue(Bic::isValid('FIOBCZPPXXX'));
        $this->assertTrue(Bic::isValid('GIBAATWW'));
        $this->assertFalse(Bic::isValid('fiobczppxxx'));
        $this->assertFalse(Bic::isValid('FIOBCZPPXX'));
        $this->assertFalse(Bic::isValid('FIOB12PPXXX'));
    }
}
