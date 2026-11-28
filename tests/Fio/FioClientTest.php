<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Fio;

use DateTimeImmutable;
use Embryo\Bank\Exception\BankUnavailable;
use Embryo\Bank\Exception\InvalidToken;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Exception\PaymentOutcomeUnknown;
use Embryo\Bank\Exception\PaymentRejected;
use Embryo\Bank\Exception\RateLimited;
use Embryo\Bank\Exception\TooManyItems;
use Embryo\Bank\Fio\FioClient;
use Embryo\Bank\Http\HttpResponse;
use Embryo\Bank\Model\DateRange;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Model\StatementFormat;
use Embryo\Bank\Model\StatementId;
use Embryo\Bank\Payment\DomesticPayment;
use Embryo\Bank\Payment\SepaPayment;
use Embryo\Bank\Tests\Support\FakeTransport;
use Embryo\Bank\Tests\Support\ImmediateThrottle;
use Embryo\Bank\Token;
use Embryo\Bank\Validation\CzechAccountNumber;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FioClientTest extends TestCase
{
    private const RAW = 'aGEMQB9Idh35fh1g51h3ekkQwyGlQaGEMQB9Idh35fh1g51h3ekkQwyGlQ1a2B3c';

    private const BASE = 'https://fioapi.fio.cz/v1/rest/';

    private FakeTransport $transport;

    private ImmediateThrottle $throttle;

    protected function setUp(): void
    {
        $this->transport = new FakeTransport;
        $this->throttle = new ImmediateThrottle;
    }

    public function test_transactions_asks_for_the_period_in_fio_xml(): void
    {
        $this->transport->willReturn($this->ok('periods.xml'));

        $statement = $this->client()->transactions(DateRange::fromStrings('2012-07-01', '2012-07-31'));

        $this->assertCount(2, $statement->transactions);
        $this->assertSame([self::BASE.'periods/…2B3c/2012-07-01/2012-07-31/transactions.xml'], $this->transport->maskedUrls());
        $this->assertSame(self::BASE.'periods/'.self::RAW.'/2012-07-01/2012-07-31/transactions.xml', $this->transport->requests[0]->url);
        $this->assertSame('GET', $this->transport->requests[0]->method);
        $this->assertSame(1, $this->throttle->runs, 'Every request goes through the throttle.');
    }

    public function test_a_range_with_too_many_movements_is_halved_and_merged(): void
    {
        $this->transport->willReturn(
            new HttpResponse(413, 'Příliš mnoho položek'),
            $this->ok('periods.xml'),
            $this->ok('empty.xml'),
        );

        $range = DateRange::fromStrings('2026-01-01', '2026-01-10');
        $statement = $this->client()->transactions($range);

        $this->assertSame([
            self::BASE.'periods/…2B3c/2026-01-01/2026-01-10/transactions.xml',
            self::BASE.'periods/…2B3c/2026-01-01/2026-01-05/transactions.xml',
            self::BASE.'periods/…2B3c/2026-01-06/2026-01-10/transactions.xml',
        ], $this->transport->maskedUrls());
        $this->assertCount(2, $statement->transactions);
        $this->assertSame('7356.22', $statement->openingBalance->amount, 'Opening balance of the first half.');
        $this->assertSame('6597.22', $statement->closingBalance->amount, 'Closing balance of the second half.');
        $this->assertSame($range, $statement->period);
    }

    public function test_a_single_day_with_too_many_movements_gives_up(): void
    {
        $this->transport->willReturn(new HttpResponse(413, ''));

        $this->expectException(TooManyItems::class);

        $this->client()->transactions(DateRange::fromStrings('2026-01-01', '2026-01-01'));
    }

    public function test_bank_errors_surface_as_typed_exceptions_without_the_token(): void
    {
        $this->transport->willReturn(new HttpResponse(500, '<html>Token '.self::RAW.' nenalezen</html>'));

        try {
            $this->client()->transactions(DateRange::lastDays(10));
            $this->fail('Expected InvalidToken.');
        } catch (InvalidToken $e) {
            $this->assertTrue($e->needsUserAction());
            $this->assertStringNotContainsString(self::RAW, $e->getMessage());
        }
    }

    public function test_rate_limit_and_network_failures_pass_through(): void
    {
        $this->transport->willReturn(new HttpResponse(409, ''), new BankUnavailable('timeout'));

        try {
            $this->client()->transactions(DateRange::lastDays(1));
        } catch (RateLimited) {
        }

        $this->expectException(BankUnavailable::class);
        $this->client()->transactions(DateRange::lastDays(1));
    }

    public function test_last_statement_id_reads_year_and_number(): void
    {
        $this->transport->willReturn(new HttpResponse(200, "2026,9\n"));

        $id = $this->client()->lastStatementId();

        $this->assertNotNull($id);
        $this->assertTrue($id->equals(new StatementId(2026, 9)));
        $this->assertSame([self::BASE.'lastStatement/…2B3c/statement'], $this->transport->maskedUrls());
    }

    public function test_no_statement_yet_is_null_and_nonsense_is_malformed(): void
    {
        $this->transport->willReturn(new HttpResponse(200, '2026,0'), new HttpResponse(200, '<html>?</html>'));

        $this->assertNull($this->client()->lastStatementId());

        $this->expectException(MalformedResponse::class);
        $this->client()->lastStatementId();
    }

    public function test_statement_downloads_the_official_statement_as_data(): void
    {
        $this->transport->willReturn($this->ok('statement.xml'));

        $statement = $this->client()->statement(new StatementId(2012, 4));

        $this->assertSame('4/2012', (string) $statement->statementId);
        $this->assertSame([self::BASE.'by-id/…2B3c/2012/4/transactions.xml'], $this->transport->maskedUrls());
    }

    public function test_a_different_statement_than_asked_for_is_refused(): void
    {
        $this->transport->willReturn($this->ok('statement.xml'));

        $this->expectException(MalformedResponse::class);

        $this->client()->statement(new StatementId(2012, 5));
    }

    public function test_statement_file_uses_fios_extension_for_every_format(): void
    {
        $expected = [
            'pdf' => 'pdf', 'csv' => 'csv', 'gpc' => 'gpc', 'html' => 'html', 'json' => 'json', 'ofx' => 'ofx',
            'bank_xml' => 'xml', 'mt940' => 'sta', 'camt053_cba' => 'cba_xml', 'camt053_sba' => 'sba_xml',
        ];

        foreach (StatementFormat::cases() as $format) {
            $this->assertSame($expected[$format->value], FioClient::extension($format), $format->name);
        }
    }

    public function test_statement_file_returns_the_bytes_as_sent(): void
    {
        $gpc = "0740000002111111111Fio banka      ...\r\n0750000002111111111...\r\n";
        $this->transport->willReturn(new HttpResponse(200, $gpc), new HttpResponse(200, "%PDF-1.7\n..."));

        $this->assertSame($gpc, $this->client()->statementFile(new StatementId(2026, 9), StatementFormat::Gpc));
        $this->assertStringStartsWith('%PDF', $this->client()->statementFile(new StatementId(2026, 9), StatementFormat::Pdf));
        $this->assertSame([
            self::BASE.'by-id/…2B3c/2026/9/transactions.gpc',
            self::BASE.'by-id/…2B3c/2026/9/transactions.pdf',
        ], $this->transport->maskedUrls());
    }

    public function test_an_empty_file_or_a_fake_pdf_is_malformed(): void
    {
        $this->transport->willReturn(new HttpResponse(200, ''), new HttpResponse(200, '<html>chyba</html>'));

        try {
            $this->client()->statementFile(new StatementId(2026, 9), StatementFormat::Mt940);
            $this->fail('An empty file must be refused.');
        } catch (MalformedResponse) {
        }

        $this->expectException(MalformedResponse::class);
        $this->client()->statementFile(new StatementId(2026, 9), StatementFormat::Pdf);
    }

    public function test_payments_go_as_one_xml_batch_with_the_token_in_the_form(): void
    {
        $this->transport->willReturn($this->ok('import-ok.xml'));

        $result = $this->client()->submitPayments('2101234567', ['sepa' => $this->sepaPayment(), 'p-17' => $this->payment()]);

        $request = $this->transport->requests[0];
        $this->assertSame('POST', $request->method);
        $this->assertSame(self::BASE.'import/', $request->url);
        $this->assertSame(['token' => self::RAW, 'type' => 'xml', 'lng' => 'cs'], $request->fields);
        $this->assertStringContainsString('<DomesticTransaction>', $request->files['file']->content);
        $this->assertSame('113126', $result->batchId);
        $this->assertSame(['p-17', 'sepa'], array_keys($result->orderMessages), 'Messages come back under the caller\'s keys, in the batch\'s order.');
        $this->assertSame(1, $this->throttle->runs);
        $this->assertStringNotContainsString(self::RAW, print_r($request, true), 'The token never shows when the request is printed.');
    }

    public function test_a_warning_is_still_an_accepted_batch(): void
    {
        $this->transport->willReturn($this->ok('import-warning.xml'));

        $this->assertTrue($this->client()->submitPayments('2101234567', [$this->payment()])->accepted());
    }

    public function test_a_refused_batch_says_why(): void
    {
        $this->transport->willReturn(new HttpResponse(400, (string) file_get_contents(__DIR__.'/../Fixtures/Fio/import-error.xml')));

        try {
            $this->client()->submitPayments('2101234567', [$this->payment(), $this->payment()]);
            $this->fail('A refused batch must throw.');
        } catch (PaymentRejected $e) {
            $this->assertFalse($e->isRetryable());
            $this->assertStringContainsString('#1: Neplatné číslo účtu příjemce.', $e->getMessage());
            $this->assertSame(1003, $e->result?->orderMessages[1][0]->code);
        }
    }

    public function test_an_order_the_bank_would_refuse_is_never_sent(): void
    {
        try {
            $this->client()->submitPayments('2101234567/2010', [$this->payment()]);
            $this->fail('A bad payer account must throw.');
        } catch (InvalidArgumentException) {
            $this->assertSame([], $this->transport->requests);
        }
    }

    /** @return array<string, array{0: HttpResponse|\Throwable}> */
    public static function unknownOutcomes(): array
    {
        return [
            'connection lost after sending' => [new BankUnavailable('Timeout', mayHaveReachedBank: true)],
            'gateway error' => [new HttpResponse(503, 'Service Unavailable')],
            'an unreadable success' => [new HttpResponse(200, 'OK')],
        ];
    }

    #[DataProvider('unknownOutcomes')]
    public function test_a_batch_that_may_have_reached_the_bank_is_never_reported_as_failed(HttpResponse|\Throwable $answer): void
    {
        $this->transport->willReturn($answer);

        try {
            $this->client()->submitPayments('2101234567', [$this->payment()]);
            $this->fail('An unknown outcome must throw.');
        } catch (PaymentOutcomeUnknown $e) {
            $this->assertFalse($e->isRetryable(), 'Repeating could pay twice (D6).');
            $this->assertTrue($e->needsUserAction());
        }
    }

    /** @return array<string, array{0: HttpResponse|\Throwable, 1: class-string}> */
    public static function refusedBeforeProcessing(): array
    {
        return [
            'never sent' => [new BankUnavailable('Could not resolve host', mayHaveReachedBank: false), BankUnavailable::class],
            'the 30-second turn' => [new HttpResponse(409, 'Conflict'), RateLimited::class],
            'a bad token' => [new HttpResponse(500, 'Internal Server Error'), InvalidToken::class],
        ];
    }

    /** @param  class-string  $exception */
    #[DataProvider('refusedBeforeProcessing')]
    public function test_a_batch_refused_before_processing_is_an_ordinary_error(HttpResponse|\Throwable $answer, string $exception): void
    {
        $this->transport->willReturn($answer);

        $this->expectException($exception);
        $this->client()->submitPayments('2101234567', [$this->payment()]);
    }

    private function payment(): DomesticPayment
    {
        return new DomesticPayment(CzechAccountNumber::parse('2000145399/0800'), new Money('1500', 'CZK'), new DateTimeImmutable('+1 day'), variableSymbol: '264072');
    }

    private function sepaPayment(): SepaPayment
    {
        return new SepaPayment(new Iban('AT611904300234573201'), new Money('18', 'EUR'), new DateTimeImmutable('+1 day'), recipientName: 'Anthropic Ireland Ltd');
    }

    private function client(): FioClient
    {
        return new FioClient(new Token(self::RAW), $this->transport, $this->throttle);
    }

    private function ok(string $fixture): HttpResponse
    {
        return new HttpResponse(200, (string) file_get_contents(__DIR__.'/../Fixtures/Fio/'.$fixture), 'text/xml;charset=UTF-8');
    }
}
