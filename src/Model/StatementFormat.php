<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * File formats an official statement can be downloaded in.
 *
 * Bank-neutral names; each bank adapter maps them to its own URL or
 * parameter (and refuses the ones it doesn't offer).
 */
enum StatementFormat: string
{
    case Pdf = 'pdf';
    case Csv = 'csv';
    /** ABO/GPC – the Czech banks' fixed-width format most accounting software imports. */
    case Gpc = 'gpc';
    case Html = 'html';
    case Json = 'json';
    case Ofx = 'ofx';
    /** The bank's own XML (for Fio: IBSchema.xsd). */
    case BankXml = 'bank_xml';
    /** SWIFT MT940 (".sta"). */
    case Mt940 = 'mt940';
    /** ISO 20022 camt.053 in the Czech Banking Association variant. */
    case Camt053Cba = 'camt053_cba';
    /** ISO 20022 camt.053 in the Slovak Banking Association variant. */
    case Camt053Sba = 'camt053_sba';

    /** Extension to save the downloaded file under. */
    public function fileExtension(): string
    {
        return match ($this) {
            self::Pdf => 'pdf',
            self::Csv => 'csv',
            self::Gpc => 'gpc',
            self::Html => 'html',
            self::Json => 'json',
            self::Ofx => 'ofx',
            self::BankXml, self::Camt053Cba, self::Camt053Sba => 'xml',
            self::Mt940 => 'sta',
        };
    }

    public function mimeType(): string
    {
        return match ($this) {
            self::Pdf => 'application/pdf',
            self::Csv => 'text/csv',
            self::Html => 'text/html',
            self::Json => 'application/json',
            self::BankXml, self::Camt053Cba, self::Camt053Sba => 'application/xml',
            self::Gpc, self::Ofx, self::Mt940 => 'text/plain',
        };
    }
}
