<?php

declare(strict_types=1);

namespace Embryo\Bank\Fio;

use DOMDocument;
use Embryo\Bank\Exception\MalformedResponse;

/** Loads a bank's XML answer - never with a DOCTYPE, never from the network. */
final class SafeXml
{
    public static function load(string $xml): DOMDocument
    {
        // No DOCTYPE, ever: a bank answer has no use for one, and refusing it
        // shuts out entity tricks (XXE, "billion laughs") at the door.
        if (preg_match('/<!DOCTYPE/i', $xml) === 1) {
            throw new MalformedResponse('Fio answer contains a DOCTYPE, refusing to parse it.');
        }

        if (trim($xml) === '') {
            throw new MalformedResponse('Fio answer is not well-formed XML: empty answer.');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET);
            $error = libxml_get_last_error();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($loaded === false) {
            $reason = $error !== false ? trim($error->message) : 'unknown error';

            throw new MalformedResponse("Fio answer is not well-formed XML: {$reason}.");
        }

        return $document;
    }
}
