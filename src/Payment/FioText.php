<?php

declare(strict_types=1);

namespace Embryo\Bank\Payment;

use Embryo\Bank\QrPayment;
use InvalidArgumentException;

/**
 * The characters Fio accepts in a payment order's text fields (Fio API,
 * "Vysvětlivky k datovým typům"): letters, digits and , . / - and a space.
 * "i" fields - a domestic payment's message and reference - take letters
 * with diacritics too; "e" and "x" fields - everything in a SEPA payment -
 * don't.
 *
 * check() refuses a text that breaks the rules; clean() makes one that
 * keeps them out of any text (an invoice number with "#", a name with "&"),
 * for the caller to use before building the order.
 */
final class FioText
{
    /** Letters with diacritics allowed ("i" fields). */
    public const DIACRITICS = true;

    /** Plain letters only ("e" and "x" fields). */
    public const PLAIN = false;

    /** Throws when $text has a character Fio refuses or is longer than $max. */
    public static function check(?string $text, int $max, bool $diacritics, string $field): void
    {
        if ($text === null) {
            return;
        }

        if (preg_match(self::pattern($diacritics), $text) !== 1) {
            throw new InvalidArgumentException(sprintf(
                '%s „%s“ obsahuje znak, který Fio nepřijme (povolená jsou písmena%s, číslice, mezera a , . / -).',
                $field, $text, $diacritics ? ' s diakritikou' : ' bez diakritiky',
            ));
        }

        if (mb_strlen($text) > $max) {
            throw new InvalidArgumentException("{$field} „{$text}“ je delší než {$max} znaků.");
        }
    }

    /**
     * $text with only the allowed characters: diacritics dropped where
     * they're not allowed, anything else a space, spaces collapsed, cut at
     * the last whole word that fits. Null when nothing is left.
     */
    public static function clean(?string $text, int $max, bool $diacritics): ?string
    {
        if ($text === null) {
            return null;
        }

        if (! $diacritics) {
            $text = strtr($text, QrPayment::LETTERS);
        }
        $text = strtr($text, ['–' => '-', '—' => '-']);
        $text = (string) preg_replace($diacritics ? '/[^\p{L}\p{N} ,.\/-]+/u' : '/[^A-Za-z0-9 ,.\/-]+/', ' ', $text);
        $text = trim((string) preg_replace('/ {2,}/', ' ', $text));

        if (mb_strlen($text) > $max) {
            $cut = mb_substr($text, 0, $max + 1);
            $space = mb_strrpos($cut, ' ');
            $text = rtrim($space !== false && $space > 0 ? mb_substr($cut, 0, $space) : mb_substr($text, 0, $max));
        }

        return $text !== '' ? $text : null;
    }

    private static function pattern(bool $diacritics): string
    {
        return $diacritics ? '/^[\p{L}\p{N} ,.\/-]*$/u' : '/^[A-Za-z0-9 ,.\/-]*$/';
    }
}
