<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use DateTimeImmutable;
use DateTimeZone;
use DOMDocument;
use DOMElement;
use Embryo\Bank\Payment\DomesticPayment;
use Embryo\Bank\Payment\PaymentOrder;
use Embryo\Bank\Payment\SepaPayment;
use InvalidArgumentException;

/**
 * A batch of payment orders as Fio XML for the import (importIB.xsd):
 * domestic payments first, then SEPA ones - Fio refuses any other order.
 * order() is the order they go in, keyed by the caller's own keys, so the
 * bank's answer about the n-th order can be traced back.
 */
final class FioPaymentXml
{
    private const DOMESTIC_STANDARD = '431001';

    private const DOMESTIC_PRIORITY = '431005';

    private const SEPA_STANDARD = '431008';

    private const SEPA_INSTANT = '431018';

    /**
     * @param  array<array-key, PaymentOrder>  $orders
     * @param  DateTimeImmutable|null  $today  the bank's today (Prague) - for the tests
     */
    public static function build(string $accountFrom, array $orders, ?DateTimeImmutable $today = null): string
    {
        if (preg_match('/^\d{1,10}$/', $accountFrom) !== 1) {
            throw new InvalidArgumentException("Účet plátce „{$accountFrom}“ má být číslo účtu u Fio bez kódu banky (nejvýš 10 číslic).");
        }
        if ($orders === []) {
            throw new InvalidArgumentException('Dávka nemá žádný příkaz.');
        }

        $today = ($today ?? new DateTimeImmutable('now', new DateTimeZone('Europe/Prague')))->format('Y-m-d');
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;
        $import = $xml->appendChild($xml->createElement('Import'));
        assert($import instanceof DOMElement);
        $import->setAttributeNS('http://www.w3.org/2001/XMLSchema-instance', 'xsi:noNamespaceSchemaLocation', 'http://www.fio.cz/schema/importIB.xsd');
        $list = $import->appendChild($xml->createElement('Orders'));
        assert($list instanceof DOMElement);

        foreach (self::order($orders) as $order) {
            if ($order->date->format('Y-m-d') < $today) {
                throw new InvalidArgumentException("Datum platby {$order->date->format('j. n. Y')} je v minulosti.");
            }
            $list->appendChild(match (true) {
                $order instanceof DomesticPayment => self::domestic($xml, $accountFrom, $order),
                $order instanceof SepaPayment => self::sepa($xml, $accountFrom, $order),
                default => throw new InvalidArgumentException('Neznámý druh příkazu '.$order::class.'.'),
            });
        }

        return (string) $xml->saveXML();
    }

    /**
     * The orders as they go into the batch: domestic, then SEPA, each in
     * the caller's order; keys kept.
     *
     * @template K of array-key
     *
     * @param  array<K, PaymentOrder>  $orders
     * @return array<K, PaymentOrder>
     */
    public static function order(array $orders): array
    {
        return array_filter($orders, fn (PaymentOrder $o) => $o instanceof DomesticPayment)
            + array_filter($orders, fn (PaymentOrder $o) => ! $o instanceof DomesticPayment);
    }

    private static function domestic(DOMDocument $xml, string $accountFrom, DomesticPayment $p): DOMElement
    {
        return self::element($xml, 'DomesticTransaction', [
            'accountFrom' => $accountFrom,
            'currency' => $p->amount->currency,
            'amount' => $p->fioAmount(),
            'accountTo' => ($p->to->prefix !== null ? $p->to->prefix.'-' : '').$p->to->number,
            'bankCode' => $p->to->bankCode,
            'ks' => $p->constantSymbol,
            'vs' => $p->variableSymbol,
            'ss' => $p->specificSymbol,
            'date' => $p->date->format('Y-m-d'),
            'messageForRecipient' => $p->message,
            'comment' => $p->reference,
            'paymentType' => $p->priority ? self::DOMESTIC_PRIORITY : self::DOMESTIC_STANDARD,
        ]);
    }

    private static function sepa(DOMDocument $xml, string $accountFrom, SepaPayment $p): DOMElement
    {
        $lines = $p->messageLines();

        return self::element($xml, 'T2Transaction', [
            'accountFrom' => $accountFrom,
            'currency' => $p->amount->currency,
            'amount' => $p->fioAmount(),
            'accountTo' => $p->to->value,
            'ks' => $p->constantSymbol,
            'vs' => $p->variableSymbol,
            'ss' => $p->specificSymbol,
            'bic' => $p->bic,
            'date' => $p->date->format('Y-m-d'),
            'comment' => $p->reference,
            'benefName' => $p->recipientName,
            'benefStreet' => $p->recipientStreet,
            'benefCity' => $p->recipientCity,
            'benefCountry' => $p->recipientCountry,
            'remittanceInfo1' => $lines[0] ?? null,
            'remittanceInfo2' => $lines[1] ?? null,
            'remittanceInfo3' => $lines[2] ?? null,
            'paymentType' => $p->instant ? self::SEPA_INSTANT : self::SEPA_STANDARD,
        ]);
    }

    /** @param  array<string, string|null>  $fields  in the schema's order; empty ones left out */
    private static function element(DOMDocument $xml, string $name, array $fields): DOMElement
    {
        $element = $xml->createElement($name);
        foreach ($fields as $field => $value) {
            if ($value !== null && $value !== '') {
                $child = $xml->createElement($field);
                $child->appendChild($xml->createTextNode($value));
                $element->appendChild($child);
            }
        }

        return $element;
    }
}
