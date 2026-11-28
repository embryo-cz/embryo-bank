<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Payment;

use DateTimeImmutable;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Payment\DomesticPayment;
use Embryo\Bank\Payment\FioText;
use Embryo\Bank\Payment\SepaPayment;
use Embryo\Bank\Validation\CzechAccountNumber;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PaymentOrderTest extends TestCase
{
    public function test_a_domestic_payment_takes_czech_texts_and_writes_two_decimals(): void
    {
        $payment = $this->domestic(amount: '1500.5', message: 'Faktura č. 2026/015, Žďár n. S.');

        $this->assertSame('1500.50', $payment->fioAmount());
        $this->assertSame('Faktura č. 2026/015, Žďár n. S.', $payment->message);
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badDomestic(): array
    {
        return [
            'zero amount' => [['amount' => '0']],
            'negative amount' => [['amount' => '-10']],
            'three decimals' => [['amount' => '1.005']],
            'variable symbol with a letter' => [['vs' => '12A']],
            'variable symbol of 11 digits' => [['vs' => '12345678901']],
            'constant symbol of 5 digits' => [['ks' => '12345']],
            'a "#" in the message' => [['message' => 'Faktura #15']],
            'a message over 140' => [['message' => str_repeat('a', 141)]],
        ];
    }

    /** @param  array<string, mixed>  $args */
    #[DataProvider('badDomestic')]
    public function test_a_domestic_payment_the_bank_would_refuse_cannot_be_made(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->domestic(...$args);
    }

    public function test_a_sepa_payment_is_in_euros_and_splits_its_message_into_lines_of_35(): void
    {
        $payment = $this->sepa(message: 'Invoice 2026-0042 for the services of October and November, thank you');

        $this->assertSame(['Invoice 2026-0042 for the services', 'of October and November, thank you'], $payment->messageLines());
        $this->assertSame('18.00', $payment->fioAmount());

        $this->expectException(InvalidArgumentException::class);
        $this->sepa(currency: 'CZK');
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function badSepa(): array
    {
        return [
            'diacritics in the name' => [['name' => 'Müller GmbH']],
            'no name' => [['name' => ' ']],
            'a bad BIC' => [['bic' => 'XX']],
            'a country of three letters' => [['country' => 'AUT']],
            'a message over three lines' => [['message' => str_repeat('abcdefghij ', 10)]],
        ];
    }

    /** @param  array<string, mixed>  $args */
    #[DataProvider('badSepa')]
    public function test_a_sepa_payment_the_bank_would_refuse_cannot_be_made(array $args): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->sepa(...$args);
    }

    public function test_clean_keeps_only_what_fio_takes(): void
    {
        $this->assertSame('Faktura 15 - Novák s.r.o.', FioText::clean('Faktura #15 – Novák & s.r.o.', 140, FioText::DIACRITICS));
        $this->assertSame('Muller Zdar', FioText::clean('Müller & Žďár', 35, FioText::PLAIN));
        $this->assertSame('Faktura za', FioText::clean('Faktura za služby', 12, FioText::DIACRITICS), 'Cut at a whole word.');
        $this->assertNull(FioText::clean('###', 10, FioText::PLAIN));

        foreach (['Faktura #15 – Novák & s.r.o.', 'Müller & Žďár'] as $text) {
            FioText::check(FioText::clean($text, 140, FioText::PLAIN), 140, FioText::PLAIN, 'text');
        }
        $this->addToAssertionCount(2);
    }

    private function domestic(string $amount = '1500', ?string $vs = '2026015', ?string $ks = null, ?string $message = null): DomesticPayment
    {
        return new DomesticPayment(
            CzechAccountNumber::parse('2000145399/0800'),
            new Money($amount, 'CZK'),
            new DateTimeImmutable('2030-01-15'),
            variableSymbol: $vs,
            constantSymbol: $ks,
            message: $message,
        );
    }

    private function sepa(string $currency = 'EUR', string $name = 'Anthropic Ireland Ltd', ?string $bic = null, ?string $country = 'IE', ?string $message = null): SepaPayment
    {
        return new SepaPayment(
            new Iban('AT611904300234573201'),
            new Money('18', $currency),
            new DateTimeImmutable('2030-01-15'),
            recipientName: $name,
            bic: $bic,
            recipientCountry: $country,
            message: $message,
        );
    }
}
