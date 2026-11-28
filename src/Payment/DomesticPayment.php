<?php

declare(strict_types=1);

namespace Embryo\Bank\Payment;

use DateTimeImmutable;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Validation\CzechAccountNumber;

/**
 * A payment to a Czech account ("platba v rámci ČR"). The account's
 * checksum was checked by CzechAccountNumber; the texts may have
 * diacritics. A priority payment costs a fee and is handled by the bank
 * first; an instant one is not in Fio's API for domestic payments - the
 * bank decides how fast a payment dated today goes.
 */
final readonly class DomesticPayment extends PaymentOrder
{
    public const MESSAGE_MAX = 140;

    /** The XSD allows 140 (the documentation says 255). */
    public const REFERENCE_MAX = 140;

    public function __construct(
        public CzechAccountNumber $to,
        Money $amount,
        DateTimeImmutable $date,
        ?string $variableSymbol = null,
        ?string $constantSymbol = null,
        ?string $specificSymbol = null,
        public ?string $message = null,
        ?string $reference = null,
        public bool $priority = false,
    ) {
        parent::__construct($amount, $date, $variableSymbol, $constantSymbol, $specificSymbol, $reference);
        FioText::check($message, self::MESSAGE_MAX, FioText::DIACRITICS, 'Zpráva pro příjemce');
        FioText::check($reference, self::REFERENCE_MAX, FioText::DIACRITICS, 'Vaše označení');
    }
}
