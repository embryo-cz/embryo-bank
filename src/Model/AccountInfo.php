<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * The account a statement or movement list belongs to.
 */
final readonly class AccountInfo
{
    public function __construct(
        public string $accountNumber,
        public string $bankCode,
        public string $currency,
        public ?string $iban = null,
        public ?string $bic = null,
    ) {}

    public function formattedAccount(): string
    {
        return $this->accountNumber.'/'.$this->bankCode;
    }
}
