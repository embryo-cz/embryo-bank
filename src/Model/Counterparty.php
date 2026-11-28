<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * The other side of a movement, as the bank reports it. Every field is
 * optional: fees, interest or card payments often have no counterparty
 * account at all.
 */
final readonly class Counterparty
{
    public function __construct(
        /** Czech "prefix-number" (e.g. "2212-2000000699") or an IBAN for foreign accounts. */
        public ?string $accountNumber = null,
        /** Czech bank code, e.g. "0300". */
        public ?string $bankCode = null,
        /** Account holder's name. */
        public ?string $accountName = null,
        public ?string $bankName = null,
        public ?string $bic = null,
    ) {}

    /** "number/bank code" the way Czechs write it, or just the number (IBAN). */
    public function formattedAccount(): ?string
    {
        if ($this->accountNumber === null) {
            return null;
        }

        return $this->bankCode !== null ? $this->accountNumber.'/'.$this->bankCode : $this->accountNumber;
    }
}
