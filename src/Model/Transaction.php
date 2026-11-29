<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

use DateTimeImmutable;

/**
 * One movement on an account.
 *
 * $id is the bank's own unique movement ID – the key for deduplication,
 * so the same movement downloaded twice is recognized. $instructionId is
 * NOT unique: one instruction can produce several movements (a foreign
 * payment and its fee, a payment and its reversal).
 *
 * Symbols stay strings: leading zeros matter ("0558" is a valid constant
 * symbol and must not become 558).
 */
final readonly class Transaction
{
    public function __construct(
        public string $id,
        public DateTimeImmutable $date,
        /** Negative for outgoing money. */
        public Money $amount,
        public Counterparty $counterparty = new Counterparty,
        public ?string $variableSymbol = null,
        public ?string $constantSymbol = null,
        public ?string $specificSymbol = null,
        /** Free text the payer identified the payment with. */
        public ?string $userIdentification = null,
        public ?string $messageForRecipient = null,
        /** Movement type as the bank labels it, e.g. "Bezhotovostní příjem". */
        public ?string $type = null,
        /** Who entered the instruction. */
        public ?string $executedBy = null,
        /** Extra detail, typically the original amount and currency of a converted payment. */
        public ?string $specification = null,
        /** The account owner's own note ("Vaše označení") – where we put our reference when sending a payment. */
        public ?string $comment = null,
        public ?string $instructionId = null,
        public ?string $payerReference = null,
        /**
         * Every column exactly as the bank sent it, keyed by the bank's own
         * column name ("ID pohybu", "Objem", …) in the bank's column order,
         * including columns no property above maps. For the caller to keep
         * as the raw record.
         *
         * @var array<string, ?string>
         */
        public array $columns = [],
    ) {}

    public function isIncoming(): bool
    {
        return ! $this->amount->isNegative();
    }
}
