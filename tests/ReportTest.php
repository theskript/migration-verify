<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests;

use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Model\Summary;
use Alder\MigrationVerify\Report;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ReportTest extends TestCase
{
    #[Test]
    public function sort_orders_by_severity_code_where_and_message_without_changing_the_input(): void
    {
        $input = [
            Fixtures::finding(Finding::WARNING, 'orphan_page', '/z/'),
            Fixtures::finding(Finding::ERROR, 'redirect_loop', '/b/'),
            Fixtures::finding(Finding::ERROR, 'missing_page', '/m/'),
            Fixtures::finding(Finding::ERROR, 'redirect_loop', '/a/', 'z'),
            Fixtures::finding(Finding::ERROR, 'redirect_loop', '/a/', 'a'),
        ];

        $sorted = Report::sort($input);

        $this->assertSame(
            ['missing_page /m/ m', 'redirect_loop /a/ a', 'redirect_loop /a/ z', 'redirect_loop /b/ m', 'orphan_page /z/ m'],
            array_map(static fn (Finding $f): string => $f->code . ' ' . $f->where . ' ' . $f->message, $sorted),
        );
        $this->assertSame('orphan_page', $input[0]->code);
    }

    #[Test]
    public function text_has_one_line_per_finding_a_summary_line_and_the_exit_code_rules(): void
    {
        $failing = new Summary(2, 1, 1, 1, 0, ['missing_page' => 1]);
        $this->assertSame(
            "ERROR missing_page /b/ - gone\nmigration-verify: FAIL (1 error, 0 warnings; 2 source pages, 1 destination page, 1 redirect)\n",
            Report::formatText([Fixtures::finding(Finding::ERROR, 'missing_page', '/b/', 'gone')], $failing),
        );

        $clean = new Summary(2, 2, 0, 0, 0, []);
        $warned = new Summary(2, 2, 0, 0, 2, ['orphan_page' => 2]);
        $this->assertSame(0, Report::exitCode($clean));
        $this->assertSame(0, Report::exitCode($warned));
        $this->assertSame(1, Report::exitCode($warned, true));
        $this->assertSame(1, Report::exitCode($failing));
        $this->assertStringStartsWith('migration-verify: PASS (0 errors, 0 warnings;', Report::formatText([], $clean));
        $this->assertStringContainsString('FAIL (0 errors, 2 warnings;', Report::formatText([], $warned, true));
    }

    #[Test]
    public function json_is_valid_with_sorted_findings_the_summary_a_result_and_an_object_for_empty_counts(): void
    {
        $summary = new Summary(2, 1, 1, 1, 1, ['missing_page' => 1, 'orphan_page' => 1]);
        $findings = [
            Fixtures::finding(Finding::WARNING, 'orphan_page', '/z/'),
            Fixtures::finding(Finding::ERROR, 'missing_page', '/m/'),
        ];

        $parsed = json_decode(Report::formatJson($findings, $summary), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('fail', $parsed['result']);
        $this->assertSame(['missing_page', 'orphan_page'], array_column($parsed['findings'], 'code'));
        $this->assertSame(
            ['sourcePages' => 2, 'destinationPages' => 1, 'redirects' => 1, 'errors' => 1, 'warnings' => 1, 'byCode' => ['missing_page' => 1, 'orphan_page' => 1]],
            $parsed['summary'],
        );

        $empty = Report::formatJson([], new Summary(1, 1, 0, 0, 0, []));
        $this->assertStringContainsString('"byCode": {}', $empty);
        $this->assertStringContainsString('"findings": []', $empty);
        $this->assertStringContainsString('"result": "pass"', $empty);
    }

    #[Test]
    public function the_same_findings_in_any_order_give_byte_identical_text_and_json(): void
    {
        $findings = [
            Fixtures::finding(Finding::ERROR, 'broken_internal_link', '/home'),
            Fixtures::finding(Finding::ERROR, 'redirect_loop', '/tips/', 'loop'),
            Fixtures::finding(Finding::ERROR, 'redirect_loop', '/advice/', 'loop'),
            Fixtures::finding(Finding::WARNING, 'orphan_page', '/JOIN'),
            Fixtures::finding(Finding::WARNING, 'orphan_page', '/news/x'),
        ];
        $summary = Summary::of(Fixtures::site([]), Fixtures::site([]), [], $findings);
        $reversed = array_reverse($findings);

        $this->assertSame(Report::formatText($findings, $summary), Report::formatText($reversed, $summary));
        $this->assertSame(Report::formatJson($findings, $summary), Report::formatJson($reversed, $summary));
        $this->assertSame(
            "ERROR broken_internal_link /home - m\nERROR redirect_loop /advice/ - loop\nERROR redirect_loop /tips/ - loop\nWARNING orphan_page /JOIN - m\nWARNING orphan_page /news/x - m\n",
            substr(Report::formatText($reversed, $summary), 0, (int) strrpos(Report::formatText($reversed, $summary), 'migration-verify:')),
        );
    }
}
