<?php

declare(strict_types=1);

namespace Embryo\Bank\Payment;

use DateTimeImmutable;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Validation\Bic;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;

/**
 * A SEPA payment in euros ("Europlatba", Fio's T2Transaction): to an IBAN,
 * the recipient's name required, texts without diacritics. The message for
 * the recipient is up to three lines of 35 characters - given as one text,
 * split here at whole words. An instant one goes by SEPA Instant (TIPS).
 */
final readonly class SepaPayment extends PaymentOrder
{
    public const NAME_MAX = 35;

    public const ADDRESS_MAX = 35;

    public const MESSAGE_LINE_MAX = 35;

    public const MESSAGE_MAX = 3 * self::MESSAGE_LINE_MAX;

    public const REFERENCE_MAX = 140;

    public function __construct(
        public Iban $to,
        Money $amount,
        DateTimeImmutable $date,
        public string $recipientName,
        public ?string $bic = null,
        public ?string $recipientStreet = null,
        public ?string $recipientCity = null,
        public ?string $recipientCountry = null,
        ?string $variableSymbol = null,
        ?string $constantSymbol = null,
        ?string $specificSymbol = null,
        public ?string $message = null,
        ?string $reference = null,
        public bool $instant = false,
    ) {
        parent::__construct($amount, $date, $variableSymbol, $constantSymbol, $specificSymbol, $reference);
        if ($amount->currency !== 'EUR') {
            throw new InvalidArgumentException("Europlatba je jen v eurech, ne v {$amount->currency}.");
        }
        if (trim($recipientName) === '') {
            throw new InvalidArgumentException('Europlatba potřebuje jméno příjemce.');
        }
        if ($bic !== null && ! Bic::isValid($bic)) {
            throw new InvalidArgumentException("Neplatný BIC „{$bic}“.");
        }
        if ($recipientCountry !== null && preg_match('/^[A-Z]{2}$/', $recipientCountry) !== 1) {
            throw new InvalidArgumentException("Země příjemce „{$recipientCountry}“ má být dvoupísmenný kód (AT, DE…).");
        }
        FioText::check($recipientName, self::NAME_MAX, FioText::PLAIN, 'Jméno příjemce');
        FioText::check($recipientStreet, self::ADDRESS_MAX, FioText::PLAIN, 'Ulice příjemce');
        FioText::check($recipientCity, self::ADDRESS_MAX, FioText::PLAIN, 'Město příjemce');
        FioText::check($message, self::MESSAGE_MAX, FioText::PLAIN, 'Zpráva pro příjemce');
        FioText::check($reference, self::REFERENCE_MAX, FioText::PLAIN, 'Vaše označení');
        if (count($this->messageLines()) > 3) {
            throw new InvalidArgumentException("Zpráva pro příjemce „{$message}“ se nevejde do tří řádků po 35 znacích.");
        }
    }

    /**
     * The message in lines of up to 35 characters, broken at spaces (a
     * word longer than a line is cut).
     *
     * @return list<string>
     */
    public function messageLines(): array
    {
        if ($this->message === null || trim($this->message) === '') {
            return [];
        }

        $lines = [];
        $line = '';
        foreach (preg_split('/ +/', trim($this->message)) ?: [] as $word) {
            while (strlen($word) > self::MESSAGE_LINE_MAX) {
                if ($line !== '') {
                    $lines[] = $line;
                    $line = '';
                }
                $lines[] = substr($word, 0, self::MESSAGE_LINE_MAX);
                $word = substr($word, self::MESSAGE_LINE_MAX);
            }
            $candidate = $line === '' ? $word : $line.' '.$word;
            if (strlen($candidate) > self::MESSAGE_LINE_MAX) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }
        if ($line !== '') {
            $lines[] = $line;
        }

        return $lines;
    }
}
