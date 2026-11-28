<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests;

use DateTimeImmutable;
use Embryo\Bank\Model\Money;
use Embryo\Bank\QrPayment;
use Embryo\Bank\Validation\CzechAccountNumber;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class QrPaymentTest extends TestCase
{
    public function test_the_example_of_the_cba_standard(): void
    {
        // Standard ČBA v1.1, 4.2.1 - the same fields, in our field order.
        $payment = new QrPayment(
            account: new Iban('CZ5855000000001265098001'),
            amount: new Money('480.5', 'CZK'),
            specificSymbol: '1234567890',
            dueDate: new DateTimeImmutable('2012-05-24'),
            message: 'Platba za zboží',
        );

        $this->assertSame('SPD*1.0*ACC:CZ5855000000001265098001*AM:480.50*CC:CZK*DT:20120524*MSG:PLATBA ZA ZBOZI*X-SS:1234567890', $payment->toSpd());
    }

    public function test_an_invoice_payment_from_a_czech_account_number(): void
    {
        $payment = new QrPayment(
            account: CzechAccountNumber::parse('2700569774/2010')->toIban(),
            amount: new Money('40430', 'CZK'),
            variableSymbol: '2610001',
            message: 'Faktura 2610001',
            recipientName: 'City Upgrade s.r.o.',
        );

        $this->assertSame('SPD*1.0*ACC:CZ1320100000002700569774*AM:40430.00*CC:CZK*MSG:FAKTURA 2610001*RN:CITY UPGRADE S.R.O.*X-VS:2610001', $payment->toSpd());
    }

    public function test_free_text_keeps_to_the_qr_alphanumeric_set_and_its_length(): void
    {
        $payment = new QrPayment(
            account: new Iban('CZ5855000000001265098001'),
            amount: new Money('1', 'CZK'),
            message: 'Žluťoučký kůň * 100% „Brána Suchdola“ – záloha; ještě další text, který je moc dlouhý pro zprávu',
            recipientName: 'Ing. arch. Lucie Kadrmanová Chytilová, architektka',
        );

        $spd = $payment->toSpd();
        preg_match('/\*MSG:([^*]*)/', $spd, $msg);
        preg_match('/\*RN:([^*]*)/', $spd, $rn);

        // Capitals without diacritics, "*" and "%" gone, cut at a whole word within 60 / 35 characters.
        $this->assertSame('ZLUTOUCKY KUN 100 BRANA SUCHDOLA - ZALOHA JESTE DALSI TEXT', $msg[1]);
        $this->assertSame('ING. ARCH. LUCIE KADRMANOVA', $rn[1]);
        $this->assertMatchesRegularExpression('#^[0-9A-Z $*+\-./:]+$#', $spd);
    }

    public function test_what_a_bank_could_not_take_is_refused(): void
    {
        $iban = new Iban('CZ5855000000001265098001');

        foreach ([
            fn () => new QrPayment($iban, new Money('0', 'CZK')),
            fn () => new QrPayment($iban, new Money('-10', 'CZK')),
            fn () => new QrPayment($iban, new Money('12345678', 'CZK')),
            fn () => new QrPayment($iban, new Money('1.005', 'CZK')),
            fn () => new QrPayment($iban, new Money('1', 'CZK'), variableSymbol: 'FV-2026'),
            fn () => new QrPayment($iban, new Money('1', 'CZK'), constantSymbol: '12345678901'),
        ] as $i => $make) {
            try {
                $make();
                $this->fail("Case {$i} was accepted.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
