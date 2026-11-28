<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Fio;

use DateTimeImmutable;
use DOMDocument;
use Embryo\Bank\Fio\FioPaymentXml;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Payment\DomesticPayment;
use Embryo\Bank\Payment\SepaPayment;
use Embryo\Bank\Validation\CzechAccountNumber;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class FioPaymentXmlTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/Fio/';

    public function test_a_batch_matches_fios_schema_with_domestic_payments_first(): void
    {
        $orders = [
            'anthropic' => $this->sepa(),
            'staga' => $this->domestic(),
            'priority' => $this->domestic(priority: true),
        ];

        $xml = FioPaymentXml::build('2101234567', $orders, new DateTimeImmutable('2030-01-15'));

        $document = new DOMDocument;
        $document->loadXML($xml);
        $this->assertTrue($document->schemaValidate(self::FIXTURES.'importIB.xsd'), 'The batch does not match importIB.xsd.');
        $this->assertSame(['staga', 'priority', 'anthropic'], array_keys(FioPaymentXml::order($orders)));

        $names = [];
        foreach ($document->getElementsByTagName('Orders')->item(0)?->childNodes ?? [] as $node) {
            if ($node instanceof \DOMElement) {
                $names[] = $node->tagName;
            }
        }
        $this->assertSame(['DomesticTransaction', 'DomesticTransaction', 'T2Transaction'], $names);
        $this->assertStringContainsString('<accountTo>19-2000145399</accountTo>', $xml);
        $this->assertStringContainsString('<amount>1500.50</amount>', $xml);
        $this->assertStringContainsString('<messageForRecipient>Faktura č. 264072</messageForRecipient>', $xml);
        $this->assertStringContainsString('<comment>Pilot P-17</comment>', $xml);
        $this->assertStringContainsString('<paymentType>431005</paymentType>', $xml);
        $this->assertStringContainsString('<paymentType>431018</paymentType>', $xml, 'An instant SEPA payment goes by TIPS.');
        $this->assertStringContainsString('<remittanceInfo2>', $xml);
        $this->assertStringNotContainsString('<ks>', $xml, 'Empty fields are left out.');
    }

    public function test_a_payment_dated_in_the_past_is_refused_before_sending(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FioPaymentXml::build('2101234567', [$this->domestic()], new DateTimeImmutable('2030-01-16'));
    }

    public function test_the_payers_account_is_a_fio_number_without_a_bank_code(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FioPaymentXml::build('2101234567/2010', [$this->domestic()], new DateTimeImmutable('2030-01-15'));
    }

    public function test_an_empty_batch_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        FioPaymentXml::build('2101234567', [], new DateTimeImmutable('2030-01-15'));
    }

    private function domestic(bool $priority = false): DomesticPayment
    {
        return new DomesticPayment(
            CzechAccountNumber::parse('19-2000145399/0800'),
            new Money('1500.5', 'CZK'),
            new DateTimeImmutable('2030-01-15'),
            variableSymbol: '264072',
            message: 'Faktura č. 264072',
            reference: 'Pilot P-17',
            priority: $priority,
        );
    }

    private function sepa(): SepaPayment
    {
        return new SepaPayment(
            new Iban('AT611904300234573201'),
            new Money('18', 'EUR'),
            new DateTimeImmutable('2030-01-15'),
            recipientName: 'Anthropic Ireland Ltd',
            bic: 'ABAGATWWXXX',
            recipientCountry: 'IE',
            message: 'Invoice 2026-0042 for the services of October and November',
            reference: 'Pilot P-18',
            instant: true,
        );
    }
}
