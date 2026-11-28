<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Model;

use DateTimeImmutable;
use Embryo\Bank\Model\AccountInfo;
use Embryo\Bank\Model\Counterparty;
use Embryo\Bank\Model\Money;
use Embryo\Bank\Model\Statement;
use Embryo\Bank\Model\StatementFormat;
use Embryo\Bank\Model\StatementId;
use Embryo\Bank\Model\Transaction;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class StatementModelTest extends TestCase
{
    public function test_statement_id_validates_and_prints_like_a_czech_statement_number(): void
    {
        $id = new StatementId(2026, 9);

        $this->assertSame('9/2026', (string) $id);
        $this->assertTrue($id->equals(new StatementId(2026, 9)));
        $this->assertFalse($id->equals(new StatementId(2025, 9)));
    }

    public function test_statement_numbering_starts_at_one(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new StatementId(2026, 0);
    }

    public function test_every_statement_format_has_a_file_extension_and_mime_type(): void
    {
        foreach (StatementFormat::cases() as $format) {
            $this->assertNotSame('', $format->fileExtension());
            $this->assertNotSame('', $format->mimeType());
        }

        $this->assertSame('sta', StatementFormat::Mt940->fileExtension());
        $this->assertSame('application/pdf', StatementFormat::Pdf->mimeType());
    }

    public function test_counterparty_formats_czech_account_and_iban(): void
    {
        $this->assertSame('2212-2000000699/2010', (new Counterparty('2212-2000000699', '2010'))->formattedAccount());
        $this->assertSame('AT611904300234573201', (new Counterparty('AT611904300234573201'))->formattedAccount());
        $this->assertNull((new Counterparty)->formattedAccount());
    }

    public function test_transaction_direction_and_symbols_keep_leading_zeros(): void
    {
        $incoming = new Transaction('1148734530', new DateTimeImmutable('2026-10-01'), new Money('1.00', 'CZK'), constantSymbol: '0558');
        $outgoing = new Transaction('1148734781', new DateTimeImmutable('2026-10-01'), new Money('-1.00', 'CZK'));

        $this->assertTrue($incoming->isIncoming());
        $this->assertFalse($outgoing->isIncoming());
        $this->assertSame('0558', $incoming->constantSymbol);
        $this->assertNull($outgoing->counterparty->accountNumber);
    }

    public function test_statement_is_official_only_with_an_id(): void
    {
        $account = new AccountInfo('2111111111', '2010', 'CZK', 'CZ7920100000002111111111', 'FIOBCZPPXXX');
        $balance = new Money('0.00', 'CZK');

        $this->assertSame('2111111111/2010', $account->formattedAccount());
        $this->assertFalse((new Statement($account, $balance, $balance, []))->isOfficial());
        $this->assertTrue((new Statement($account, $balance, $balance, [], statementId: new StatementId(2026, 9)))->isOfficial());
    }
}
