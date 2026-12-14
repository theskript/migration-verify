<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests;

use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CliTest extends TestCase
{
    private const BROKEN_REPORT = <<<'TXT'
ERROR broken_internal_link /home - link /events has no destination page, redirect or media file
ERROR content_changed /news/spring-plant-sale/ - body differs at word 6 (source 26 words, destination 26 words)
ERROR duplicate_url /join - 2 destination pages share this url (ids 13, 41)
ERROR image_missing /projects/community-beds - image unresolved:0b6f4d52-7e1a-4c93-a2d8-5f3e9c7b1a64 is not in destination media
ERROR missing_page /events/ - source page has no destination page and no redirect to one
ERROR redirect_loop /advice/ - loop: /advice/ -> /tips/ -> /advice/
ERROR redirect_loop /tips/ - loop: /tips/ -> /advice/ -> /tips/
ERROR redirect_missing /contact/ - destination url /about/contact differs from the source url but redirects.csv has no row for it
ERROR redirect_status /news/archive/ - status 307 is not 301 (or 308)
ERROR redirect_target_missing /news/old-photos/ - target /gallery/ is not a destination page
WARNING orphan_page /JOIN - no source page maps to this destination page (id 41)
WARNING orphan_page /news/winter-tool-clinic - no source page maps to this destination page (id 40)
WARNING redirect_chain /old-plots/ - chain of 2 redirects: /old-plots/ -> /plots/ -> /projects/community-beds
WARNING redirect_status /news/autumn-bulb-order/ - status 302 is temporary; expected 301
migration-verify: FAIL (10 errors, 4 warnings; 8 source pages, 9 destination pages, 8 redirects)

TXT;

    /** @var list<string> */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->temporaryFiles = [];
    }

    #[Test]
    public function the_clean_sample_exits_0_and_prints_a_pass_line(): void
    {
        [$code, $stdout, $stderr] = $this->cli($this->args());

        $this->assertSame(0, $code);
        $this->assertSame('', $stderr);
        $this->assertSame(
            "migration-verify: PASS (0 errors, 0 warnings; 8 source pages, 8 destination pages, 3 redirects)\n",
            $stdout,
        );
    }

    #[Test]
    public function the_broken_sample_exits_1_with_the_documented_report(): void
    {
        [$code, $stdout, $stderr] = $this->cli($this->args('destination-broken.json', 'redirects-broken.csv'));

        $this->assertSame(1, $code);
        $this->assertSame('', $stderr);
        $this->assertSame(self::BROKEN_REPORT, $stdout);
    }

    #[Test]
    public function a_missing_input_file_exits_2_with_a_one_line_reason_on_stderr(): void
    {
        [$code, $stdout, $stderr] = $this->cli([
            '--source', Fixtures::root() . '/sample/does-not-exist.xml',
            '--destination', Fixtures::sample('destination.json'),
            '--redirects', Fixtures::sample('redirects.csv'),
        ]);

        $this->assertSame(2, $code);
        $this->assertSame('', $stdout);
        $this->assertCount(1, explode("\n", trim($stderr)));
        $this->assertMatchesRegularExpression('/^migration-verify: source: cannot read /', $stderr);
    }

    #[Test]
    public function malformed_xml_exits_2_and_names_the_source(): void
    {
        $bad = $this->temporaryFile('<rss><channel><item></channel></rss>');

        [$code, $stdout, $stderr] = $this->cli(['--source', $bad, '--destination', Fixtures::sample('destination.json'), '--redirects', Fixtures::sample('redirects.csv')]);

        $this->assertSame(2, $code);
        $this->assertSame('', $stdout);
        $this->assertCount(1, explode("\n", trim($stderr)));
        $this->assertMatchesRegularExpression('/^migration-verify: source: invalid XML/', $stderr);
    }

    #[Test]
    public function invalid_json_exits_2_and_names_the_destination(): void
    {
        $bad = $this->temporaryFile('{"data": [');

        [$code, , $stderr] = $this->cli(['--source', Fixtures::sample('source.xml'), '--destination', $bad, '--redirects', Fixtures::sample('redirects.csv')]);

        $this->assertSame(2, $code);
        $this->assertCount(1, explode("\n", trim($stderr)));
        $this->assertMatchesRegularExpression('/^migration-verify: destination: invalid JSON/', $stderr);
    }

    #[Test]
    public function a_redirects_file_with_the_wrong_header_exits_2(): void
    {
        $bad = $this->temporaryFile("from,to\n/a/,/b/\n");

        [$code, , $stderr] = $this->cli(['--source', Fixtures::sample('source.xml'), '--destination', Fixtures::sample('destination.json'), '--redirects', $bad]);

        $this->assertSame(2, $code);
        $this->assertMatchesRegularExpression('/^migration-verify: redirects: header must be old,new,status/', $stderr);
    }

    #[Test]
    public function usage_errors_exit_2_for_a_missing_option_a_missing_value_and_an_unknown_option(): void
    {
        [$code, , $stderr] = $this->cli(['--source', Fixtures::sample('source.xml')]);
        $this->assertSame(2, $code);
        $this->assertStringContainsString('missing --destination', $stderr);

        [$code, , $stderr] = $this->cli(['--source']);
        $this->assertSame(2, $code);
        $this->assertStringContainsString('--source needs a file path', $stderr);

        [$code, , $stderr] = $this->cli([...$this->args(), '--verbose']);
        $this->assertSame(2, $code);
        $this->assertStringContainsString('unknown argument --verbose', $stderr);
    }

    #[Test]
    public function json_prints_parseable_output_whose_counts_match_the_findings(): void
    {
        $args = [...$this->args('destination-broken.json', 'redirects-broken.csv'), '--json'];

        [$code, $stdout, $stderr] = $this->cli($args);
        [, $again] = $this->cli($args);

        $this->assertSame(1, $code);
        $this->assertSame('', $stderr);
        $this->assertSame($stdout, $again);
        $parsed = json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('fail', $parsed['result']);
        $this->assertSame(10, $parsed['summary']['errors']);
        $this->assertSame(4, $parsed['summary']['warnings']);
        $this->assertCount(14, $parsed['findings']);
        $this->assertSame(14, array_sum($parsed['summary']['byCode']));
        $this->assertSame(10, count(array_filter($parsed['findings'], static fn (array $f): bool => $f['severity'] === 'error')));
        $this->assertSame(4, count(array_filter($parsed['findings'], static fn (array $f): bool => $f['severity'] === 'warning')));
    }

    #[Test]
    public function fail_on_warning_turns_a_warning_only_run_from_exit_0_into_exit_1(): void
    {
        $destination = json_decode((string) file_get_contents(Fixtures::sample('destination.json')), true, 512, JSON_THROW_ON_ERROR);
        $destination['data'][] = Fixtures::node(30, '/extra', ['title' => 'Extra']);
        $extra = $this->temporaryFile(json_encode($destination, JSON_THROW_ON_ERROR));
        $args = ['--source', Fixtures::sample('source.xml'), '--destination', $extra, '--redirects', Fixtures::sample('redirects.csv')];

        [$plainCode, $plain] = $this->cli($args);
        [$strictCode, $strict] = $this->cli([...$args, '--fail-on-warning']);

        $this->assertSame(0, $plainCode);
        $this->assertStringStartsWith('WARNING orphan_page /extra - ', $plain);
        $this->assertStringContainsString('PASS (0 errors, 1 warning;', $plain);
        $this->assertSame(1, $strictCode);
        $this->assertStringContainsString('FAIL (0 errors, 1 warning;', $strict);
    }

    /** @return list<string> */
    private function args(string $destination = 'destination.json', string $redirects = 'redirects.csv'): array
    {
        return [
            '--source', Fixtures::sample('source.xml'),
            '--destination', Fixtures::sample($destination),
            '--redirects', Fixtures::sample($redirects),
        ];
    }

    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'mv-');
        $this->assertNotFalse($path);
        file_put_contents($path, $contents);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    /**
     * @param list<string> $args
     *
     * @return array{0: int, 1: string, 2: string}
     */
    private function cli(array $args): array
    {
        $process = proc_open(
            [PHP_BINARY, Fixtures::root() . '/bin/migration-verify', ...$args],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($process), $stdout, $stderr];
    }
}
