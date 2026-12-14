<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests;

use Alder\MigrationVerify\Checks;
use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Reader\DrupalJsonApiReader;
use Alder\MigrationVerify\Reader\RedirectCsvReader;
use Alder\MigrationVerify\Reader\WxrReader;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class SamplesTest extends TestCase
{
    #[Test]
    public function every_file_under_sample_parses_with_the_readers(): void
    {
        $source = WxrReader::fromFile(Fixtures::sample('source.xml'));
        $this->assertCount(8, $source->pages);
        $this->assertCount(3, $source->media);
        $this->assertCount(8, DrupalJsonApiReader::fromFile(Fixtures::sample('destination.json'))->pages);
        $this->assertCount(9, DrupalJsonApiReader::fromFile(Fixtures::sample('destination-broken.json'))->pages);
        $this->assertCount(3, RedirectCsvReader::fromFile(Fixtures::sample('redirects.csv')));
        $this->assertCount(8, RedirectCsvReader::fromFile(Fixtures::sample('redirects-broken.csv')));
    }

    #[Test]
    public function wordpress_and_drupal_exports_reduce_to_the_same_neutral_model(): void
    {
        $source = WxrReader::fromFile(Fixtures::sample('source.xml'));
        $destination = DrupalJsonApiReader::fromFile(Fixtures::sample('destination.json'));

        $this->assertSame(
            array_map(static fn ($p): string => $p->id . ' ' . $p->title, $source->pages),
            array_map(static fn ($p): string => $p->id . ' ' . $p->title, $destination->pages),
        );
        $this->assertSame(['/wp-content/uploads/2023/09/clubhouse.jpg'], $source->pages[1]->images);
        $this->assertSame(['/sites/default/files/clubhouse.jpg'], $destination->pages[1]->images);
    }

    #[Test]
    public function the_clean_sample_has_no_findings_at_all(): void
    {
        $findings = Checks::all(
            WxrReader::fromFile(Fixtures::sample('source.xml')),
            DrupalJsonApiReader::fromFile(Fixtures::sample('destination.json')),
            RedirectCsvReader::fromFile(Fixtures::sample('redirects.csv')),
        );

        $this->assertSame([], $findings);
    }

    #[Test]
    public function the_broken_sample_produces_every_check_code_with_a_stable_count_and_the_readme_names_them(): void
    {
        $findings = Checks::all(
            WxrReader::fromFile(Fixtures::sample('source.xml')),
            DrupalJsonApiReader::fromFile(Fixtures::sample('destination-broken.json')),
            RedirectCsvReader::fromFile(Fixtures::sample('redirects-broken.csv')),
        );

        $counts = array_count_values(Fixtures::codes($findings));
        ksort($counts);
        $this->assertSame(
            [
                'broken_internal_link' => 1,
                'content_changed' => 1,
                'duplicate_url' => 1,
                'image_missing' => 1,
                'missing_page' => 1,
                'orphan_page' => 2,
                'redirect_chain' => 1,
                'redirect_loop' => 2,
                'redirect_missing' => 1,
                'redirect_status' => 2,
                'redirect_target_missing' => 1,
            ],
            $counts,
        );
        $this->assertSame(10, count(array_filter($findings, static fn (Finding $f): bool => $f->severity === Finding::ERROR)));
        $this->assertSame(4, count(array_filter($findings, static fn (Finding $f): bool => $f->severity === Finding::WARNING)));

        $readme = (string) file_get_contents(Fixtures::root() . '/README.md');
        foreach (Checks::CODES as $code) {
            $this->assertStringContainsString('`' . $code . '`', $readme, 'README lacks ' . $code);
        }
    }
}
