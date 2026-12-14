<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Reader\RedirectCsvReader;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class RedirectCsvReaderTest extends TestCase
{
    #[Test]
    public function parse_csv_handles_quoted_commas_doubled_quotes_and_crlf(): void
    {
        $rows = RedirectCsvReader::parseCsv("a,\"b,c\",d\r\n\"say \"\"hi\"\"\",,x\r\n");

        $this->assertSame([['a', 'b,c', 'd'], ['say "hi"', '', 'x']], $rows);
    }

    #[Test]
    public function parse_csv_skips_blank_lines_strips_a_bom_and_rejects_an_unterminated_quote(): void
    {
        $this->assertSame([['a', 'b'], ['1', '2']], RedirectCsvReader::parseCsv("a,b\n\n1,2"));
        $this->assertSame([['old', 'new']], RedirectCsvReader::parseCsv("\xEF\xBB\xBFold,new\n"));
        $this->assertSame([], RedirectCsvReader::parseCsv(''));

        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches('/^unterminated quoted field$/');

        RedirectCsvReader::parseCsv("a,\"b\n");
    }

    #[Test]
    public function reads_rows_into_redirects_trimming_fields_and_keeping_a_quoted_comma(): void
    {
        $rows = RedirectCsvReader::parse("Old, New ,STATUS\n/a/, /b/ ,301\n\"/c,d/\",/e/,302\n");

        $this->assertCount(2, $rows);
        $this->assertSame(['/a/', '/b/', '301'], [$rows[0]->old, $rows[0]->new, $rows[0]->status]);
        $this->assertSame(['/c,d/', '/e/', '302'], [$rows[1]->old, $rows[1]->new, $rows[1]->status]);
    }

    #[Test]
    #[DataProvider('invalidFiles')]
    public function rejects_a_wrong_header_row_shape_empty_url_or_empty_file(string $text, string $pattern): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches($pattern);

        RedirectCsvReader::parse($text);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidFiles(): iterable
    {
        yield 'wrong header' => ["from,to,code\n/a/,/b/,301\n", '/^redirects: header must be old,new,status \(found from,to,code\)$/'];
        yield 'two columns' => ["old,new,status\n/a/,/b/\n", '/^redirects: row 1 has 2 columns, expected 3$/'];
        yield 'empty old url' => ["old,new,status\n,/b/,301\n", '/^redirects: row 1 has an empty old or new url$/'];
        yield 'empty file' => ['', '/^redirects: file is empty/'];
        yield 'unterminated quote' => ["old,new,status\n\"/a/,/b/,301\n", '/^redirects: unterminated quoted field$/'];
    }

    #[Test]
    public function reads_the_sample_files_and_reports_a_missing_file(): void
    {
        $this->assertCount(3, RedirectCsvReader::fromFile(Fixtures::sample('redirects.csv')));
        $this->assertCount(8, RedirectCsvReader::fromFile(Fixtures::sample('redirects-broken.csv')));

        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches('/^redirects: cannot read /');

        RedirectCsvReader::fromFile(Fixtures::root() . '/sample/does-not-exist.csv');
    }
}
