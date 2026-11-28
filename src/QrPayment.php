<?php

declare(strict_types=1);

namespace Embryo\Bank;

use DateTimeInterface;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Validation\Iban;
use InvalidArgumentException;

/**
 * "QR Platba" - a payment order as the string for a QR code, by the Czech
 * Banking Association standard (Short Payment Descriptor, SPD 1.0,
 * standard ČBA v1.1). Print the QR code with error correction M.
 *
 * Only the fields every Czech bank reads (ČBA table 3) - account, amount,
 * currency, due date, message and the symbols - plus the recipient's name,
 * which banks that don't read it skip. Free text is written in capitals
 * without diacritics: values then stay in the QR alphanumeric set, which
 * makes a smaller code that reads more reliably (ČBA, chapter 4).
 */
final readonly class QrPayment
{
    private const MESSAGE_MAX = 60;

    private const NAME_MAX = 35;

    public function __construct(
        public Iban $account,
        public Money $amount,
        public ?string $variableSymbol = null,
        public ?string $specificSymbol = null,
        public ?string $constantSymbol = null,
        public ?DateTimeInterface $dueDate = null,
        public ?string $message = null,
        public ?string $recipientName = null,
    ) {
        if ($amount->isNegative() || $amount->isZero()) {
            throw new InvalidArgumentException('QR platba potřebuje kladnou částku.');
        }
        if (preg_match('/^\d{1,7}(\.\d{1,2})?$/', $amount->amount) !== 1) {
            throw new InvalidArgumentException("Částka {$amount->amount} se do QR platby nevejde (nejvýš 10 znaků a 2 desetinná místa).");
        }
        foreach (['variabilní' => $variableSymbol, 'specifický' => $specificSymbol, 'konstantní' => $constantSymbol] as $label => $symbol) {
            if ($symbol !== null && preg_match('/^\d{1,10}$/', $symbol) !== 1) {
                throw new InvalidArgumentException("Neplatný {$label} symbol „{$symbol}“: nejvýš 10 číslic.");
            }
        }
    }

    /** The string to encode in the QR code. */
    public function toSpd(): string
    {
        $fields = [
            'ACC' => (string) $this->account,
            'AM' => self::amount($this->amount->amount),
            'CC' => $this->amount->currency,
            'DT' => $this->dueDate?->format('Ymd'),
            'MSG' => self::text($this->message, self::MESSAGE_MAX),
            'RN' => self::text($this->recipientName, self::NAME_MAX),
            'X-VS' => $this->variableSymbol,
            'X-SS' => $this->specificSymbol,
            'X-KS' => $this->constantSymbol,
        ];

        $spd = 'SPD*1.0';
        foreach ($fields as $key => $value) {
            if ($value !== null && $value !== '') {
                $spd .= '*'.$key.':'.$value;
            }
        }

        return $spd;
    }

    /** Always two decimals: "480.5" -> "480.50". */
    private static function amount(string $amount): string
    {
        [$integer, $fraction] = explode('.', $amount.'.');

        return $integer.'.'.str_pad($fraction, 2, '0');
    }

    /**
     * Capitals without diacritics, only the QR alphanumeric characters;
     * "*" and "%" (the format's separator and escape) become spaces.
     */
    private static function text(?string $text, int $max): ?string
    {
        if ($text === null) {
            return null;
        }

        $text = mb_strtoupper(strtr($text, self::LETTERS));
        $text = (string) preg_replace('/[^0-9A-Z $+\-.\/:]+/', ' ', $text);
        $text = trim((string) preg_replace('/ {2,}/', ' ', $text));

        // Too long: cut at the last whole word that fits, not mid-word.
        if (strlen($text) > $max) {
            $cut = substr($text, 0, $max + 1);
            $space = strrpos($cut, ' ');
            $text = rtrim($space !== false ? substr($cut, 0, $space) : substr($text, 0, $max));
        }

        return $text !== '' ? $text : null;
    }

    /** Letters with diacritics of the languages our clients write in. */
    /** Shared with FioText, which writes SEPA texts without diacritics the same way. */
    public const LETTERS = [
        'á' => 'a', 'ä' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'ë' => 'e', 'í' => 'i',
        'ĺ' => 'l', 'ľ' => 'l', 'ň' => 'n', 'ó' => 'o', 'ô' => 'o', 'ö' => 'o', 'ŕ' => 'r', 'ř' => 'r',
        'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ü' => 'u', 'ý' => 'y', 'ž' => 'z', 'ß' => 'ss',
        'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
        'Á' => 'A', 'Ä' => 'A', 'Č' => 'C', 'Ď' => 'D', 'É' => 'E', 'Ě' => 'E', 'Ë' => 'E', 'Í' => 'I',
        'Ĺ' => 'L', 'Ľ' => 'L', 'Ň' => 'N', 'Ó' => 'O', 'Ô' => 'O', 'Ö' => 'O', 'Ŕ' => 'R', 'Ř' => 'R',
        'Š' => 'S', 'Ť' => 'T', 'Ú' => 'U', 'Ů' => 'U', 'Ü' => 'U', 'Ý' => 'Y', 'Ž' => 'Z',
        'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
        '–' => '-', '—' => '-', '„' => ' ', '“' => ' ', '”' => ' ',
    ];
}
