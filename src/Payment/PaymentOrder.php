<?php

declare(strict_types=1);

namespace Embryo\Bank\Payment;

use DateTimeImmutable;
use Embryo\Bank\Model\Money;
use InvalidArgumentException;

/**
 * A payment order for the bank to carry out on a day - what is common to
 * a domestic and a SEPA payment. Checked whole when made: an order that
 * exists can be sent.
 *
 * $reference is "Vaše označení" - the payer's own note the bank gives back
 * with the movement, so the caller can pair the payment with its order.
 */
abstract readonly class PaymentOrder
{
    public function __construct(
        public Money $amount,
        public DateTimeImmutable $date,
        public ?string $variableSymbol = null,
        public ?string $constantSymbol = null,
        public ?string $specificSymbol = null,
        public ?string $reference = null,
    ) {
        if ($amount->isNegative() || $amount->isZero()) {
            throw new InvalidArgumentException("Platba potřebuje kladnou částku, ne {$amount}.");
        }
        if (preg_match('/^\d{1,15}(\.\d{1,2})?$/', $amount->amount) !== 1) {
            throw new InvalidArgumentException("Částka {$amount->amount} má víc než dvě desetinná místa.");
        }
        foreach (['Variabilní' => [$variableSymbol, 10], 'Konstantní' => [$constantSymbol, 4], 'Specifický' => [$specificSymbol, 10]] as $label => [$symbol, $length]) {
            if ($symbol !== null && preg_match('/^\d{1,'.$length.'}$/', $symbol) !== 1) {
                throw new InvalidArgumentException("{$label} symbol „{$symbol}“ smí mít nejvýš {$length} číslic.");
            }
        }
    }

    /** The amount as Fio writes it: always two decimals. */
    public function fioAmount(): string
    {
        [$integer, $fraction] = explode('.', $this->amount->amount.'.');

        return $integer.'.'.str_pad($fraction, 2, '0');
    }
}
