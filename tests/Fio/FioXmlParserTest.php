<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Fio;

use DOMDocument;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Fio\FioXmlParser;
use Embryo\Bank\Model\Statement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FioXmlParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/Fio/';

    /**
     * The fixtures are only worth something if they look like real Fio
     * answers – so they must pass Fio's own schema.
     */
    #[DataProvider('fixtures')]
    public function test_fixtures_conform_to_fios_published_schema(string $file): void
    {
        // The XSD declares targetNamespace="http://www.fio.cz/IBSchema", but
        // the documented answers carry no namespace; drop it to validate them.
        $schema = (string) preg_replace('/\s+targetNamespace="[^"]*"/', '', (string) file_get_contents(self::FIXTURES.'IBSchema.xsd'));

        $document = new DOMDocument;
        $document->load(self::FIXTURES.$file);

        $this->assertTrue($document->schemaValidateSource($schema), "{$file} does not match IBSchema.xsd");
    }

    public static function fixtures(): array
    {
        return [['periods.xml'], ['statement.xml'], ['all-columns.xml'], ['empty.xml']];
    }

    public function test_it_reads_account_balances_period_and_movements(): void
    {
        $statement = $this->parse('periods.xml');

        $this->assertSame('2111111111/2010', $statement->account->formattedAccount());
        $this->assertSame('CZ7920100000002111111111', $statement->account->iban);
        $this->assertSame('FIOBCZPPXXX', $statement->account->bic);
        $this->assertSame('7356.22', $statement->openingBalance->amount);
        $this->assertSame('7321.22', $statement->closingBalance->amount);
        $this->assertSame('2012-07-01', $statement->period?->from->format('Y-m-d'));
        $this->assertSame('2012-07-31', $statement->period?->to->format('Y-m-d'));
        $this->assertFalse($statement->isOfficial());

        $this->assertCount(2, $statement->transactions);
        $first = $statement->transactions[0];
        $this->assertSame('1147608196', $first->id);
        $this->assertSame('2012-07-27', $first->date->format('Y-m-d'));
        $this->assertSame('-15.00 CZK', (string) $first->amount);
        $this->assertSame('2222233333/2010', $first->counterparty->formattedAccount());
        $this->assertSame('Fio banka, a.s.', $first->counterparty->bankName);
        $this->assertNull($first->userIdentification, 'A blank column is null, not " ".');
        $this->assertSame('Platba převodem uvnitř banky', $first->type);
        $this->assertSame('Novák, Jan', $first->executedBy);
        $this->assertSame('Můj test', $first->comment);
        $this->assertSame('2102392862', $first->instructionId);
        $this->assertNull($statement->transactions[1]->comment);
    }

    public function test_it_reads_every_documented_column(): void
    {
        $t = $this->parse('all-columns.xml')->transactions[0];

        $this->assertSame('26001234567', $t->id);
        $this->assertSame('25000.00 CZK', (string) $t->amount);
        $this->assertTrue($t->isIncoming());
        $this->assertSame('AT611904300234573201', $t->counterparty->accountNumber);
        $this->assertSame('Hans Gruber GmbH', $t->counterparty->accountName);
        $this->assertSame('0300', $t->counterparty->bankCode);
        $this->assertSame('Erste Bank der oesterreichischen Sparkassen AG', $t->counterparty->bankName);
        $this->assertSame('GIBAATWWXXX', $t->counterparty->bic);
        $this->assertSame('0558', $t->constantSymbol);
        $this->assertSame('0026014', $t->variableSymbol, 'Leading zeros of symbols must survive.');
        $this->assertSame('1234567890', $t->specificSymbol);
        $this->assertSame('Rechnung 26-014', $t->userIdentification);
        $this->assertSame('Studie Kostelec – záloha', $t->messageForRecipient);
        $this->assertSame('Bezhotovostní příjem', $t->type);
        $this->assertSame('Gruber, Hans', $t->executedBy);
        $this->assertSame('1000.00 EUR', $t->specification);
        $this->assertSame('Pilot P-42', $t->comment);
        $this->assertSame('31002345678', $t->instructionId);
        $this->assertSame('RF18539007547034', $t->payerReference);
        $this->assertSame('0026014', $t->columns['VS']);
        $this->assertSame('Bezhotovostní příjem', $t->columns['Typ']);
    }

    public function test_it_keeps_every_column_as_the_raw_record(): void
    {
        $first = $this->parse('periods.xml')->transactions[0];

        $this->assertSame('Datum', array_key_first($first->columns), 'Columns come in the bank\'s column order.');
        $this->assertSame('-15.00', $first->columns['Objem']);
        $this->assertSame('1147608196', $first->columns['ID pohybu']);
        $this->assertArrayHasKey('Uživatelská identifikace', $first->columns);
        $this->assertNull($first->columns['Uživatelská identifikace'], 'A blank column is kept as null.');
    }

    public function test_it_recognizes_an_official_statement(): void
    {
        $statement = $this->parse('statement.xml');

        $this->assertTrue($statement->isOfficial());
        $this->assertSame('4/2012', (string) $statement->statementId);
        $this->assertNull($statement->period);
        $this->assertSame('7.76', $statement->transactions[0]->amount->amount);
        $this->assertSame(
            $statement->transactions[0]->instructionId,
            $statement->transactions[1]->instructionId,
            'Interest and its tax share one instruction ID – it is not unique.',
        );
    }

    public function test_a_period_without_movements_is_an_empty_list(): void
    {
        $statement = $this->parse('empty.xml');

        $this->assertSame([], $statement->transactions);
        $this->assertTrue($statement->openingBalance->equals($statement->closingBalance));
    }

    public function test_it_does_not_depend_on_a_namespace_or_element_order(): void
    {
        $xml = <<<'XML'
            <AccountStatement xmlns="http://www.fio.cz/IBSchema">
              <Info>
                <closingBalance>10.00</closingBalance><openingBalance>0</openingBalance>
                <currency>EUR</currency><bankId>2010</bankId><accountId>2111111112</accountId>
              </Info>
              <TransactionList><Transaction>
                <column_1>10.00</column_1><column_14>EUR</column_14>
                <column_0>2026-10-01+02:00</column_0><column_22>1</column_22>
              </Transaction></TransactionList>
            </AccountStatement>
            XML;

        $statement = (new FioXmlParser)->parse($xml);

        $this->assertSame('10.00 EUR', (string) $statement->transactions[0]->amount);
        $this->assertNull($statement->account->iban);
    }

    #[DataProvider('brokenAnswers')]
    public function test_anything_unreadable_is_a_malformed_response(string $xml, string $expectedMessage): void
    {
        $this->expectException(MalformedResponse::class);
        $this->expectExceptionMessage($expectedMessage);

        (new FioXmlParser)->parse($xml);
    }

    public static function brokenAnswers(): array
    {
        $info = '<Info><accountId>1</accountId><bankId>2010</bankId><currency>CZK</currency><openingBalance>0</openingBalance><closingBalance>0</closingBalance></Info>';
        $movement = fn (string $columns) => "<AccountStatement>{$info}<TransactionList><Transaction>{$columns}</Transaction></TransactionList></AccountStatement>";
        $ok = '<column_22>1</column_22><column_0>2026-10-01+02:00</column_0><column_14>CZK</column_14>';

        return [
            'empty body' => ['', 'not well-formed'],
            'html error page' => ['<html><body>Chyba</body></html>', 'not an AccountStatement'],
            'truncated xml' => ['<AccountStatement><Info>', 'not well-formed'],
            'missing info' => ['<AccountStatement/>', 'no Info'],
            'missing balance' => ['<AccountStatement><Info><accountId>1</accountId><bankId>2010</bankId><currency>CZK</currency></Info></AccountStatement>', 'openingBalance'],
            'missing amount' => [$movement($ok), 'lacks amount'],
            'comma amount' => [$movement($ok.'<column_1>12,50</column_1>'), 'invalid amount'],
            'missing id' => [$movement('<column_0>2026-10-01</column_0><column_1>1</column_1><column_14>CZK</column_14>'), 'lacks id'],
            'impossible date' => [$movement('<column_22>1</column_22><column_0>2026-02-30+01:00</column_0><column_1>1</column_1><column_14>CZK</column_14>'), 'invalid date'],
            'bad currency' => [$movement('<column_22>1</column_22><column_0>2026-10-01</column_0><column_1>1</column_1><column_14>Kč</column_14>'), 'invalid currency'],
        ];
    }

    public function test_it_refuses_doctype_and_external_entities(): void
    {
        $secret = tempnam(sys_get_temp_dir(), 'xxe');
        file_put_contents($secret, 'SECRET-FILE-CONTENT');

        $xml = '<?xml version="1.0"?><!DOCTYPE a [<!ENTITY x SYSTEM "file://'.$secret.'">]>'
            .'<AccountStatement><Info><accountId>&x;</accountId></Info></AccountStatement>';

        try {
            (new FioXmlParser)->parse($xml);
            $this->fail('A DOCTYPE must be refused.');
        } catch (MalformedResponse $e) {
            $this->assertStringContainsString('DOCTYPE', $e->getMessage());
            $this->assertStringNotContainsString('SECRET-FILE-CONTENT', $e->getMessage());
        } finally {
            unlink($secret);
        }
    }

    private function parse(string $fixture): Statement
    {
        return (new FioXmlParser)->parse((string) file_get_contents(self::FIXTURES.$fixture));
    }
}
