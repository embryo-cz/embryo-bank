<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * A list of movements with its account and balances – either an official
 * statement ($statementId set) or the movements of an arbitrary period.
 */
final readonly class Statement
{
    /**
     * @param  list<Transaction>  $transactions
     */
    public function __construct(
        public AccountInfo $account,
        public Money $openingBalance,
        public Money $closingBalance,
        public array $transactions,
        public ?DateRange $period = null,
        public ?StatementId $statementId = null,
    ) {}

    public function isOfficial(): bool
    {
        return $this->statementId !== null;
    }
}
