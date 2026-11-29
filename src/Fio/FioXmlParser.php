<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Model\AccountInfo;
use Embryo\Bank\Model\Counterparty;
use Embryo\Bank\Model\DateRange;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Model\Statement;
use Embryo\Bank\Model\StatementId;
use Embryo\Bank\Model\Transaction;
use InvalidArgumentException;

/**
 * Reads Fio's XML movement list ("AccountStatement", IBSchema.xsd).
 *
 * Elements are matched by local name, in any order and with or without
 * a namespace: the published XSD declares one, the documented responses
 * carry none. Every value stays a string until it is validated – amounts
 * in particular never pass through a float.
 *
 * Anything missing or unreadable raises MalformedResponse; nothing is
 * silently skipped, because a skipped movement would be a lost payment.
 */
final class FioXmlParser
{
    /** Fio's numbered columns (see "Struktura TransactionList" in the docs). */
    private const COLUMNS = [
        'id' => 22,
        'date' => 0,
        'amount' => 1,
        'currency' => 14,
        'counterAccount' => 2,
        'counterAccountName' => 10,
        'counterBankCode' => 3,
        'counterBankName' => 12,
        'constantSymbol' => 4,
        'variableSymbol' => 5,
        'specificSymbol' => 6,
        'userIdentification' => 7,
        'messageForRecipient' => 16,
        'type' => 8,
        'executedBy' => 9,
        'specification' => 18,
        'comment' => 25,
        'counterBic' => 26,
        'instructionId' => 17,
        'payerReference' => 27,
    ];

    public function parse(string $xml): Statement
    {
        $root = $this->load($xml)->documentElement;

        if ($root === null || $root->localName !== 'AccountStatement') {
            throw new MalformedResponse('Fio answered with XML that is not an AccountStatement (root: '.($root?->localName ?? 'none').').');
        }

        $info = $this->child($root, 'Info') ?? throw new MalformedResponse('Fio statement has no Info element.');
        $account = $this->account($info);

        $transactions = [];
        $list = $this->child($root, 'TransactionList');
        foreach ($list !== null ? $this->children($list, 'Transaction') : [] as $index => $element) {
            $transactions[] = $this->transaction($element, $index);
        }

        return new Statement(
            account: $account,
            openingBalance: $this->money($this->required($info, 'openingBalance'), $account->currency, 'openingBalance'),
            closingBalance: $this->money($this->required($info, 'closingBalance'), $account->currency, 'closingBalance'),
            transactions: $transactions,
            period: $this->period($info),
            statementId: $this->statementId($info),
        );
    }

    private function load(string $xml): DOMDocument
    {
        return SafeXml::load($xml);
    }

    private function account(DOMElement $info): AccountInfo
    {
        $currency = $this->required($info, 'currency');

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new MalformedResponse("Fio statement has an invalid currency \"{$currency}\".");
        }

        return new AccountInfo(
            accountNumber: $this->required($info, 'accountId'),
            bankCode: $this->required($info, 'bankId'),
            currency: $currency,
            iban: $this->optional($info, 'iban'),
            bic: $this->optional($info, 'bic'),
        );
    }

    private function transaction(DOMElement $element, int $index): Transaction
    {
        $columns = [];
        $names = [];
        foreach ($element->childNodes as $node) {
            if ($node instanceof DOMElement && preg_match('/^column_?(\d+)$/i', (string) $node->localName, $m) === 1) {
                $value = trim($node->textContent);
                $columns[(int) $m[1]] = $value !== '' ? $value : null;
                $name = trim($node->getAttribute('name'));
                $names[(int) $m[1]] = $name !== '' ? $name : 'column_'.$m[1];
            }
        }
        ksort($names);
        $raw = [];
        foreach ($names as $number => $name) {
            $raw[$name] = $columns[$number];
        }

        $value = fn (string $name): ?string => $columns[self::COLUMNS[$name]] ?? null;
        $require = function (string $name) use ($value, $index): string {
            return $value($name) ?? throw new MalformedResponse("Fio movement #{$index} lacks {$name} (column ".self::COLUMNS[$name].').');
        };

        $id = $require('id');
        if (preg_match('/^\d+$/', $id) !== 1) {
            throw new MalformedResponse("Fio movement #{$index} has an invalid ID \"{$id}\".");
        }

        $currency = $require('currency');
        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1) {
            throw new MalformedResponse("Fio movement {$id} has an invalid currency \"{$currency}\".");
        }

        return new Transaction(
            id: $id,
            date: $this->date($require('date'), "movement {$id}"),
            amount: $this->money($require('amount'), $currency, "movement {$id}"),
            counterparty: new Counterparty(
                accountNumber: $value('counterAccount'),
                bankCode: $value('counterBankCode'),
                accountName: $value('counterAccountName'),
                bankName: $value('counterBankName'),
                bic: $value('counterBic'),
            ),
            variableSymbol: $value('variableSymbol'),
            constantSymbol: $value('constantSymbol'),
            specificSymbol: $value('specificSymbol'),
            userIdentification: $value('userIdentification'),
            messageForRecipient: $value('messageForRecipient'),
            type: $value('type'),
            executedBy: $value('executedBy'),
            specification: $value('specification'),
            comment: $value('comment'),
            instructionId: $value('instructionId'),
            payerReference: $value('payerReference'),
            columns: $raw,
        );
    }

    private function period(DOMElement $info): ?DateRange
    {
        $start = $this->optional($info, 'dateStart');
        $end = $this->optional($info, 'dateEnd');

        if ($start === null || $end === null) {
            return null;
        }

        try {
            return new DateRange($this->date($start, 'dateStart'), $this->date($end, 'dateEnd'));
        } catch (InvalidArgumentException $e) {
            throw new MalformedResponse("Fio statement has an invalid period: {$e->getMessage()}", previous: $e);
        }
    }

    private function statementId(DOMElement $info): ?StatementId
    {
        $year = $this->optional($info, 'yearList');
        $number = $this->optional($info, 'idList');

        if ($year === null || $number === null) {
            return null;
        }

        if (preg_match('/^\d+$/', $year.$number) !== 1) {
            throw new MalformedResponse("Fio statement has an invalid number \"{$number}/{$year}\".");
        }

        try {
            return new StatementId((int) $year, (int) $number);
        } catch (InvalidArgumentException $e) {
            throw new MalformedResponse("Fio statement has an invalid number: {$e->getMessage()}", previous: $e);
        }
    }

    /** "2012-07-27+02:00" (xs:date with offset) → that calendar day in Prague. */
    private function date(string $value, string $what): DateTimeImmutable
    {
        if (preg_match('/^(\d{4}-\d{2}-\d{2})(?:Z|[+-]\d{2}:?\d{2})?$/', $value, $m) === 1) {
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1], new DateTimeZone(DateRange::TIME_ZONE));

            if ($date !== false && $date->format('Y-m-d') === $m[1]) {
                return $date;
            }
        }

        throw new MalformedResponse("Fio {$what} has an invalid date \"{$value}\".");
    }

    private function money(string $amount, string $currency, string $what): Money
    {
        try {
            return new Money($amount, $currency);
        } catch (InvalidArgumentException $e) {
            throw new MalformedResponse("Fio {$what} has an invalid amount \"{$amount}\".", previous: $e);
        }
    }

    private function required(DOMElement $parent, string $name): string
    {
        return $this->optional($parent, $name) ?? throw new MalformedResponse("Fio statement Info lacks {$name}.");
    }

    private function optional(DOMElement $parent, string $name): ?string
    {
        $value = $this->child($parent, $name)?->textContent;
        $value = $value !== null ? trim($value) : null;

        return $value !== '' ? $value : null;
    }

    private function child(DOMElement $parent, string $name): ?DOMElement
    {
        return $this->children($parent, $name)[0] ?? null;
    }

    /** @return list<DOMElement> */
    private function children(DOMElement $parent, string $name): array
    {
        $found = [];
        foreach ($parent->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === $name) {
                $found[] = $node;
            }
        }

        return $found;
    }
}
