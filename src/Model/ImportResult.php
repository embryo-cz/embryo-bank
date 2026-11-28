<?php

declare(strict_types=1);

namespace Embryo\Bank\Model;

/**
 * The bank's answer to a batch of payment orders. $batchId is the bank's
 * number of the batch (Fio's idInstruction) - the orders wait under it for
 * authorization in internet banking.
 *
 * $orderMessages are keyed as the caller keyed the orders it sent, so a
 * message is traced back to its order; $sums are the batch's totals per
 * currency, as decimal strings.
 *
 * @phpstan-type Sum array{credit: ?string, debit: ?string}
 */
final readonly class ImportResult
{
    /**
     * @param  list<string>  $messages  about the batch as a whole
     * @param  array<array-key, list<OrderMessage>>  $orderMessages
     * @param  array<string, array{credit: ?string, debit: ?string}>  $sums
     */
    public function __construct(
        public ImportStatus $status,
        public int $errorCode,
        public ?string $batchId,
        public array $messages = [],
        public array $orderMessages = [],
        public array $sums = [],
    ) {}

    /** Taken by the bank - waiting for authorization; a warning still means accepted. */
    public function accepted(): bool
    {
        return $this->status->accepted();
    }

    /** Every message, the batch's and the orders', as one line each - for a log or a person. */
    public function summary(): string
    {
        $lines = $this->messages;
        foreach ($this->orderMessages as $key => $messages) {
            foreach ($messages as $message) {
                if ($message->status !== ImportStatus::Ok) {
                    $lines[] = "#{$key}: {$message->text}";
                }
            }
        }

        return implode("\n", $lines);
    }
}
