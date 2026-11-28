<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use Embryo\Bank\Exception\BankException;
use Embryo\Bank\Exception\BankUnavailable;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Exception\PaymentOutcomeUnknown;
use Embryo\Bank\Exception\PaymentRejected;
use Embryo\Bank\Exception\TooManyItems;
use Embryo\Bank\Http\HttpRequest;
use Embryo\Bank\Http\HttpResponse;
use Embryo\Bank\Http\Transport;
use Embryo\Bank\Http\UploadedFile;
use Embryo\Bank\Model\DateRange;
use Embryo\Bank\Model\ImportResult;
use Embryo\Bank\Model\Statement;
use Embryo\Bank\Model\StatementFormat;
use Embryo\Bank\Model\StatementId;
use Embryo\Bank\Payment\PaymentOrder;
use Embryo\Bank\Throttle\Throttle;
use Embryo\Bank\Token;

/**
 * Reads one Fio account through the Fio API (v1, documentation 1.9) and
 * sends payment orders from it.
 *
 * One client = one account = one token. Every request goes through the
 * throttle (one per 30 s per token); every failure surfaces as a
 * BankException subclass.
 *
 * Movements are fetched by period ("periods"), never "since the last
 * download" ("last"): the bank-side cursor of "last" moves even when we
 * fail to store what it returned, which silently loses movements.
 * Downloading an overlapping period again is harmless – the caller
 * deduplicates by Transaction::$id.
 */
final class FioClient
{
    public const BASE_URL = 'https://fioapi.fio.cz/v1/rest/';

    public function __construct(
        private readonly Token $token,
        private readonly Transport $transport,
        private readonly Throttle $throttle,
        private readonly FioXmlParser $parser = new FioXmlParser,
        private readonly string $baseUrl = self::BASE_URL,
        private readonly FioImportParser $importParser = new FioImportParser,
    ) {}

    /**
     * Movements dated within $range.
     *
     * If the bank refuses the range as too large (over 50 000 movements),
     * it is halved and both halves are fetched and merged – each extra
     * request costs another 30-second turn, so this is a safety net, not
     * a way to download years at once.
     *
     * @throws BankException
     */
    public function transactions(DateRange $range): Statement
    {
        try {
            return $this->parse($this->get(sprintf(
                'periods/%s/%s/%s/transactions.xml',
                $this->token->reveal(),
                $range->from->format('Y-m-d'),
                $range->to->format('Y-m-d'),
            )));
        } catch (TooManyItems $e) {
            if ($range->days() < 2) {
                throw $e;
            }

            [$first, $second] = $range->split((int) ceil($range->days() / 2));

            return $this->merge($this->transactions($first), $this->transactions($second), $range);
        }
    }

    /**
     * The newest official statement, or null if the account has none yet.
     *
     * @throws BankException
     */
    public function lastStatementId(): ?StatementId
    {
        $body = trim($this->get(sprintf('lastStatement/%s/statement', $this->token->reveal()))->body);

        // Not documented; observed in other Fio integrations as "year,number"
        // (e.g. "2026,9"). Verified against the live account before relying on it.
        if (preg_match('/^(\d{4})\s*[,;\/]\s*(\d+)$/', $body, $m) !== 1) {
            throw new MalformedResponse('Fio answered the last statement request with an unexpected text: "'.mb_substr($this->token->maskIn($body), 0, 100).'".');
        }

        return (int) $m[2] === 0 ? null : new StatementId((int) $m[1], (int) $m[2]);
    }

    /**
     * An official statement as data.
     *
     * @throws BankException
     */
    public function statement(StatementId $id): Statement
    {
        $statement = $this->parse($this->get($this->statementPath($id, 'xml')));

        if ($statement->statementId !== null && ! $statement->statementId->equals($id)) {
            throw new MalformedResponse("Fio returned statement {$statement->statementId} when asked for {$id}.");
        }

        return $statement;
    }

    /**
     * An official statement as a file in $format, byte for byte as the bank
     * sent it (PDF for people, GPC/MT940/camt.053 for accounting software).
     *
     * @throws BankException
     */
    public function statementFile(StatementId $id, StatementFormat $format): string
    {
        $body = $this->get($this->statementPath($id, self::extension($format)))->body;

        if ($body === '') {
            throw new MalformedResponse("Fio returned an empty {$format->value} file for statement {$id}.");
        }

        if ($format === StatementFormat::Pdf && ! str_starts_with($body, '%PDF')) {
            throw new MalformedResponse("Fio returned something other than a PDF for statement {$id}.");
        }

        return $body;
    }

    /**
     * Sends payment orders from the account $accountFrom (its number at Fio,
     * no bank code) as one batch. Accepted orders wait for authorization in
     * internet banking - nothing is paid until a person confirms them there
     * (doc/08 D7). The orders are checked before anything is sent; the
     * result's messages are keyed as $orders are.
     *
     * Never repeat a call that ended in PaymentOutcomeUnknown (doc/08 D6):
     * the batch may be in the bank already.
     *
     * @param  array<array-key, PaymentOrder>  $orders
     * @param  \DateTimeImmutable|null  $today  the bank's today (Prague) - the caller's clock, now when left out
     *
     * @throws PaymentRejected the bank refused the batch, none of it was accepted
     * @throws PaymentOutcomeUnknown it may have reached the bank - check internet banking
     * @throws BankException refused before processing (token, 30-second turn) or provably never sent
     * @throws \InvalidArgumentException an order the bank would refuse - nothing was sent
     */
    public function submitPayments(string $accountFrom, array $orders, string $language = 'cs', ?\DateTimeImmutable $today = null): ImportResult
    {
        $xml = FioPaymentXml::build($accountFrom, $orders, $today);
        $keys = [];
        foreach (array_keys(FioPaymentXml::order($orders)) as $i => $key) {
            $keys[$i + 1] = $key;
        }

        $request = HttpRequest::postMultipart(
            $this->baseUrl.'import/',
            $this->token,
            ['token' => $this->token->reveal(), 'type' => 'xml', 'lng' => $language],
            ['file' => new UploadedFile('prikazy.xml', $xml, 'application/xml')],
        );

        try {
            $response = $this->throttle->run($this->token, fn (): HttpResponse => $this->transport->send($request));
        } catch (BankUnavailable $e) {
            if ($e->mayHaveReachedBank) {
                throw new PaymentOutcomeUnknown('The payment batch may have reached Fio, but no answer came back: '.$e->getMessage(), $e->httpStatus, $e);
            }

            throw $e;
        }

        try {
            // The bank answers in its import format, whatever the HTTP status.
            $result = $this->importParser->parse($response->body, $keys);
        } catch (MalformedResponse $e) {
            // Fio's own refusals come before any processing: a bad request, the
            // 30-second turn, a bad token (500). Any other server error, or an
            // unreadable "success", may hide an accepted batch.
            if (! $response->isSuccessful() && $response->status <= 500) {
                throw FioErrors::fromHttpStatus($response->status, $response->body, $this->token);
            }

            throw new PaymentOutcomeUnknown("Fio answered the payment batch with HTTP {$response->status} and an answer that can't be read: {$e->getMessage()}", $response->status, $e);
        }

        if (! $result->accepted()) {
            throw new PaymentRejected("Fio refused the payment batch ({$result->status->value}, code {$result->errorCode}): ".$result->summary(), $result, $response->status);
        }

        return $result;
    }

    /** The URL suffix Fio uses for each statement format. */
    public static function extension(StatementFormat $format): string
    {
        return match ($format) {
            StatementFormat::Pdf => 'pdf',
            StatementFormat::Csv => 'csv',
            StatementFormat::Gpc => 'gpc',
            StatementFormat::Html => 'html',
            StatementFormat::Json => 'json',
            StatementFormat::Ofx => 'ofx',
            StatementFormat::BankXml => 'xml',
            StatementFormat::Mt940 => 'sta',
            StatementFormat::Camt053Cba => 'cba_xml',
            StatementFormat::Camt053Sba => 'sba_xml',
        };
    }

    private function statementPath(StatementId $id, string $extension): string
    {
        return sprintf('by-id/%s/%d/%d/transactions.%s', $this->token->reveal(), $id->year, $id->number, $extension);
    }

    private function get(string $path): HttpResponse
    {
        $request = HttpRequest::get($this->baseUrl.$path, $this->token);

        $response = $this->throttle->run($this->token, fn (): HttpResponse => $this->transport->send($request));

        if (! $response->isSuccessful()) {
            throw FioErrors::fromHttpStatus($response->status, $response->body, $this->token);
        }

        return $response;
    }

    private function parse(HttpResponse $response): Statement
    {
        return $this->parser->parse($response->body);
    }

    private function merge(Statement $first, Statement $second, DateRange $range): Statement
    {
        return new Statement(
            account: $first->account,
            openingBalance: $first->openingBalance,
            closingBalance: $second->closingBalance,
            transactions: [...$first->transactions, ...$second->transactions],
            period: $range,
        );
    }
}
