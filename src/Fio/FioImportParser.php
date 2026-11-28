<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use DOMElement;
use DOMNode;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Model\ImportResult;
use Embryo\Bank\Model\ImportStatus;
use Embryo\Bank\Model\OrderMessage;

/**
 * Reads Fio's answer to a payment import (responseImport.xsd): the status,
 * the batch number, messages and the totals; a detail's id is taken as the
 * order's position in the batch, counted from 1 (confirmed by the live
 * check, 2026-11-17). Elements are matched by local
 * name, so a namespace, declared or not, makes no difference.
 */
final class FioImportParser
{
    /**
     * @param  array<int, array-key>  $keys  position in the batch (from 1) => the caller's key of the order
     *
     * @throws MalformedResponse when the answer is not an import result
     */
    public function parse(string $xml, array $keys = []): ImportResult
    {
        $root = SafeXml::load($xml)->documentElement;
        if ($root === null || $root->localName !== 'responseImport') {
            throw new MalformedResponse('Fio answer to the import is not a responseImport.');
        }

        $result = self::child($root, 'result') ?? throw new MalformedResponse('Fio answer to the import has no result.');
        $status = ImportStatus::tryFrom(strtolower(self::text($result, 'status') ?? ''))
            ?? throw new MalformedResponse('Fio answer to the import has an unknown status "'.self::text($result, 'status').'".');
        $code = self::text($result, 'errorCode');
        if ($code === null || preg_match('/^\d+$/', $code) !== 1) {
            throw new MalformedResponse('Fio answer to the import has no error code.');
        }

        $messages = [];
        foreach (self::children($result, 'message') as $message) {
            $text = trim($message->textContent);
            if ($text !== '') {
                $messages[] = $text;
            }
        }

        $sums = [];
        foreach (self::children(self::child($result, 'sums'), 'sum') as $sum) {
            $sums[$sum->getAttribute('id')] = ['credit' => self::text($sum, 'sumCredit'), 'debit' => self::text($sum, 'sumDebet')];
        }

        $orderMessages = [];
        foreach (self::children(self::child($root, 'ordersDetails'), 'detail') as $detail) {
            $position = (int) $detail->getAttribute('id');
            $key = $keys[$position] ?? $position;
            foreach (self::children(self::child($detail, 'messages'), 'message') as $message) {
                $orderMessages[$key][] = new OrderMessage(
                    ImportStatus::tryFrom(strtolower($message->getAttribute('status'))) ?? $status,
                    (int) $message->getAttribute('errorCode'),
                    trim($message->textContent),
                );
            }
        }

        $batch = self::text($result, 'idInstruction');

        return new ImportResult($status, (int) $code, $batch, $messages, $orderMessages, $sums);
    }

    private static function child(?DOMNode $parent, string $name): ?DOMElement
    {
        return self::children($parent, $name)[0] ?? null;
    }

    /** @return list<DOMElement> */
    private static function children(?DOMNode $parent, string $name): array
    {
        $found = [];
        foreach ($parent?->childNodes ?? [] as $node) {
            if ($node instanceof DOMElement && $node->localName === $name) {
                $found[] = $node;
            }
        }

        return $found;
    }

    private static function text(DOMElement $parent, string $name): ?string
    {
        $value = self::child($parent, $name)?->textContent;
        $value = $value !== null ? trim($value) : null;

        return $value !== '' ? $value : null;
    }
}
