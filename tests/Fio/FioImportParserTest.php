<?php

declare(strict_types=1);

namespace Embryo\Bank\Tests\Fio;

use DOMDocument;
use Embryo\Bank\Exception\MalformedResponse;
use Embryo\Bank\Fio\FioImportParser;
use Embryo\Bank\Model\ImportStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * import-live-ok.xml is Fio's real answer from the live check (doc/08 O4,
 * 2026-11-17, an unauthorized batch of 1 Kč); the others are built by
 * responseImport.xsd, as Fio documents no example.
 */
final class FioImportParserTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../Fixtures/Fio/';

    /** @return array<string, array{0: string}> */
    public static function fixtures(): array
    {
        return ['live' => ['import-live-ok.xml'], 'ok' => ['import-ok.xml'], 'warning' => ['import-warning.xml'], 'error' => ['import-error.xml']];
    }

    #[DataProvider('fixtures')]
    public function test_the_sample_answers_match_fios_schema(string $file): void
    {
        $document = new DOMDocument;
        $document->load(self::FIXTURES.$file);
        $this->assertTrue($document->schemaValidate(self::FIXTURES.'responseImport.xsd'));
    }

    public function test_an_accepted_batch_has_its_number_sums_and_messages_by_the_callers_keys(): void
    {
        $result = (new FioImportParser)->parse($this->fixture('import-ok.xml'), [1 => 'staga', 2 => 'anthropic']);

        $this->assertTrue($result->accepted());
        $this->assertSame(ImportStatus::Ok, $result->status);
        $this->assertSame('113126', $result->batchId);
        $this->assertSame(['credit' => '0', 'debit' => '1500.00'], $result->sums['CZK']);
        $this->assertSame(['staga', 'anthropic'], array_keys($result->orderMessages));
        $this->assertSame('', $result->summary(), 'Nothing to report when all is well.');
    }

    public function test_the_real_answer_counts_the_orders_from_one(): void
    {
        $result = (new FioImportParser)->parse($this->fixture('import-live-ok.xml'), [1 => 'test']);

        $this->assertTrue($result->accepted());
        $this->assertSame('3787037063', $result->batchId);
        $this->assertSame(['credit' => '0', 'debit' => '1.00'], $result->sums['CZK']);
        $this->assertSame('OK', $result->orderMessages['test'][0]->text);
    }

    public function test_a_warning_is_accepted_with_its_message(): void
    {
        $result = (new FioImportParser)->parse($this->fixture('import-warning.xml'), [1 => 'p-17']);

        $this->assertTrue($result->accepted());
        $this->assertSame(1015, $result->orderMessages['p-17'][0]->code);
        $this->assertSame('#p-17: Měna účtu příjemce se liší od měny platby.', $result->summary());
    }

    public function test_an_error_is_not_accepted_and_says_which_order(): void
    {
        $result = (new FioImportParser)->parse($this->fixture('import-error.xml'), [1 => 'a', 2 => 'b']);

        $this->assertFalse($result->accepted());
        $this->assertNull($result->batchId);
        $this->assertSame("Dávka obsahuje chybné příkazy.\n#b: Neplatné číslo účtu příjemce.", $result->summary());
    }

    public function test_something_else_than_an_import_answer_is_malformed(): void
    {
        $this->expectException(MalformedResponse::class);
        (new FioImportParser)->parse('<html><body>Service unavailable</body></html>');
    }

    private function fixture(string $file): string
    {
        return (string) file_get_contents(self::FIXTURES.$file);
    }
}
