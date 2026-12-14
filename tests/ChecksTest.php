<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests;

use Alder\MigrationVerify\Checks;
use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Model\Summary;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ChecksTest extends TestCase
{
    #[Test]
    public function maps_a_source_page_by_id_then_by_url_then_through_its_redirect(): void
    {
        $source = Fixtures::site([
            Fixtures::page(1, '/renamed/'),
            Fixtures::page(2, '/same/'),
            Fixtures::page(3, '/old/'),
            Fixtures::page(4, '/nowhere/'),
        ]);
        $destination = Fixtures::site([
            Fixtures::page(1, '/changed/'),
            Fixtures::page(20, '/SAME'),
            Fixtures::page(30, '/new/'),
        ]);

        $pairs = Checks::mapPages($source, $destination, [Fixtures::row('/old/', '/new/')]);

        $this->assertSame('/changed/', $pairs[0]->destination?->url);
        $this->assertSame('/SAME', $pairs[1]->destination?->url);
        $this->assertSame('/new/', $pairs[2]->destination?->url);
        $this->assertNull($pairs[3]->destination);
    }

    #[Test]
    public function missing_page_flags_a_source_page_with_no_destination_page_and_no_usable_redirect(): void
    {
        $source = Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/b/'), Fixtures::page(3, '/c/')]);
        $destination = Fixtures::site([Fixtures::page(1, '/a/')]);

        $found = Checks::missingPage($source, $destination, [Fixtures::row('/c/', '/nowhere/')]);

        $this->assertSame(['/b/', '/c/'], Fixtures::wheres($found));
        $this->assertSame('missing_page', $found[0]->code);
        $this->assertSame(Finding::ERROR, $found[0]->severity);
        $this->assertSame([], Checks::missingPage($source, Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/x/'), Fixtures::page(9, '/c/')]), []));
    }

    #[Test]
    public function content_changed_ignores_markup_entities_whitespace_and_case(): void
    {
        $source = Fixtures::site([Fixtures::page(1, '/a/', 'Plant  Sale', '<p>Hello&nbsp;World &amp; friends</p>')]);
        $destination = Fixtures::site([Fixtures::page(1, '/a', 'plant sale', '<div>hello   world & FRIENDS</div>')]);

        $this->assertSame([], Checks::contentChanged($source, $destination, []));
    }

    #[Test]
    public function content_changed_reports_the_first_differing_word_and_counts_never_the_body(): void
    {
        $source = Fixtures::site([Fixtures::page(1, '/a/', 'T', '<p>one two three four</p>')]);
        $destination = Fixtures::site([Fixtures::page(1, '/a/', 'T', '<p>one two 3 four five</p>')]);

        $found = Checks::contentChanged($source, $destination, []);

        $this->assertCount(1, $found);
        $this->assertSame('content_changed', $found[0]->code);
        $this->assertSame(Finding::ERROR, $found[0]->severity);
        $this->assertSame('/a/', $found[0]->where);
        $this->assertSame('body differs at word 3 (source 4 words, destination 5 words)', $found[0]->message);

        $titles = Checks::contentChanged(
            Fixtures::site([Fixtures::page(1, '/a/', 'A', ''), Fixtures::page(2, '/b/', 'T', '')]),
            Fixtures::site([Fixtures::page(1, '/a/', 'B', '<p></p>'), Fixtures::page(2, '/b/', 'T', 'text')]),
            [],
        );
        $this->assertSame(
            [
                'title differs at word 1 (source 1 word, destination 1 word)',
                'body differs at word 1 (source 0 words, destination 1 word)',
            ],
            array_map(static fn (Finding $f): string => $f->message, $titles),
        );
    }

    #[Test]
    public function redirect_missing_flags_a_moved_page_without_a_row_and_accepts_a_row_or_an_unchanged_url(): void
    {
        $source = Fixtures::site([Fixtures::page(1, '/old/'), Fixtures::page(2, '/same/'), Fixtures::page(3, '/moved/')]);
        $destination = Fixtures::site([Fixtures::page(1, '/new/'), Fixtures::page(2, '/same'), Fixtures::page(3, '/fresh/')]);

        $found = Checks::redirectMissing($source, $destination, [Fixtures::row('/MOVED', '/fresh/')]);

        $this->assertSame(['/old/'], Fixtures::wheres($found));
        $this->assertSame('redirect_missing', $found[0]->code);
        $this->assertSame(Finding::ERROR, $found[0]->severity);
        $this->assertSame('destination url /new/ differs from the source url but redirects.csv has no row for it', $found[0]->message);
    }

    #[Test]
    public function redirect_target_missing_flags_a_target_that_is_not_a_page_and_accepts_slash_case_and_old_urls(): void
    {
        $destination = Fixtures::site([Fixtures::page(1, '/a/')]);

        $found = Checks::redirectTargetMissing($destination, [Fixtures::row('/x/', '/a/'), Fixtures::row('/y/', '/gone/')]);

        $this->assertSame(['/y/'], Fixtures::wheres($found));
        $this->assertSame('target /gone/ is not a destination page', $found[0]->message);
        $this->assertSame(
            [],
            Checks::redirectTargetMissing($destination, [Fixtures::row('/x/', '/A'), Fixtures::row('/p/', '/q/'), Fixtures::row('/q/', '/a/')]),
        );
    }

    #[Test]
    public function redirect_chains_reports_chains_of_three_loops_of_two_and_self_redirects(): void
    {
        $chain = Checks::redirectChains([Fixtures::row('/a/', '/b/'), Fixtures::row('/b/', '/c/'), Fixtures::row('/c/', '/d/')]);
        $this->assertSame(['/a/', '/b/'], Fixtures::wheres($chain));
        $this->assertSame(['redirect_chain', 'redirect_chain'], Fixtures::codes($chain));
        $this->assertSame(Finding::WARNING, $chain[0]->severity);
        $this->assertSame('chain of 3 redirects: /a/ -> /b/ -> /c/ -> /d/', $chain[0]->message);
        $this->assertSame('chain of 2 redirects: /b/ -> /c/ -> /d/', $chain[1]->message);

        $loop = Checks::redirectChains([Fixtures::row('/a/', '/b/'), Fixtures::row('/b/', '/a/')]);
        $this->assertSame(
            [
                ['redirect_loop', Finding::ERROR, '/a/', 'loop: /a/ -> /b/ -> /a/'],
                ['redirect_loop', Finding::ERROR, '/b/', 'loop: /b/ -> /a/ -> /b/'],
            ],
            array_map(static fn (Finding $f): array => [$f->code, $f->severity, $f->where, $f->message], $loop),
        );

        $self = Checks::redirectChains([Fixtures::row('/s/', '/s/')]);
        $this->assertSame(['loop: /s/ -> /s/'], array_map(static fn (Finding $f): string => $f->message, $self));
        $this->assertSame([], Checks::redirectChains([Fixtures::row('/x/', '/a/')]));
    }

    #[Test]
    public function redirect_status_accepts_301_and_308_warns_on_302_and_errors_on_anything_else(): void
    {
        $this->assertSame(
            [],
            Checks::redirectStatus([Fixtures::row('/1/', '/x/', '301'), Fixtures::row('/2/', '/x/', '308'), Fixtures::row('/3/', '/x/', ' 301 ')]),
        );

        $found = Checks::redirectStatus([
            Fixtures::row('/1/', '/x/', '302'),
            Fixtures::row('/2/', '/x/', '307'),
            Fixtures::row('/3/', '/x/', '410'),
            Fixtures::row('/4/', '/x/', 'abc'),
        ]);

        $this->assertSame(
            [['/1/', Finding::WARNING], ['/2/', Finding::ERROR], ['/3/', Finding::ERROR], ['/4/', Finding::ERROR]],
            array_map(static fn (Finding $f): array => [$f->where, $f->severity], $found),
        );
        $this->assertSame('status 302 is temporary; expected 301', $found[0]->message);
        $this->assertSame('status 307 is not 301 (or 308)', $found[1]->message);
    }

    #[Test]
    public function broken_internal_link_flags_an_unresolved_link_once_and_ignores_external_mail_fragment_and_protocol_relative_links(): void
    {
        $body = '<a href="/gone/">x</a> <a href="/gone/">again</a> <a href="https://example.org/">e</a> '
            . '<a href="mailto:club@example.org">m</a> <a href="#top">t</a> <a href="//cdn.example.org/x">c</a>';

        $found = Checks::brokenInternalLink(Fixtures::site([Fixtures::page(1, '/a/', 'T', $body)]), []);

        $this->assertCount(1, $found);
        $this->assertSame('broken_internal_link', $found[0]->code);
        $this->assertSame('/a/', $found[0]->where);
        $this->assertSame('link /gone/ has no destination page, redirect or media file', $found[0]->message);
    }

    #[Test]
    public function broken_internal_link_accepts_links_to_a_page_a_redirect_or_a_media_file_however_written(): void
    {
        $body = '<a href="/a">1</a><a href="/B/?x=1#s">2</a><a href=\'/b/?x=1&amp;y=2\'>3</a>'
            . '<a href="/old/">4</a><a href="/files/menu.pdf">5</a><a class="k" href="/">6</a>';
        $destination = Fixtures::site(
            [Fixtures::page(1, '/a/', 'T', $body), Fixtures::page(2, '/b/'), Fixtures::page(3, '/')],
            ['/files/menu.pdf'],
        );

        $this->assertSame([], Checks::brokenInternalLink($destination, [Fixtures::row('/old/', '/b/')]));
    }

    #[Test]
    public function image_missing_flags_an_image_absent_from_the_media_list_case_sensitively(): void
    {
        $destination = Fixtures::site(
            [Fixtures::page(1, '/a/', 'T', '', ['/m/a.jpg', '/m/B.jpg']), Fixtures::page(2, '/b/')],
            ['/m/a.jpg', '/m/b.jpg'],
        );

        $found = Checks::imageMissing($destination);

        $this->assertCount(1, $found);
        $this->assertSame('image_missing', $found[0]->code);
        $this->assertSame('/a/', $found[0]->where);
        $this->assertSame('image /m/B.jpg is not in destination media', $found[0]->message);
    }

    #[Test]
    public function orphan_page_warns_about_unmapped_destination_pages_but_not_those_mapped_by_id_url_or_redirect(): void
    {
        $found = Checks::orphanPage(
            Fixtures::site([Fixtures::page(1, '/a/')]),
            Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/extra/')]),
            [],
        );
        $this->assertCount(1, $found);
        $this->assertSame(Finding::WARNING, $found[0]->severity);
        $this->assertSame('/extra/', $found[0]->where);
        $this->assertSame('no source page maps to this destination page (id 2)', $found[0]->message);

        $source = Fixtures::site([Fixtures::page(1, '/old/'), Fixtures::page(2, '/same/'), Fixtures::page(3, '/r/')]);
        $destination = Fixtures::site([Fixtures::page(1, '/new/'), Fixtures::page(5, '/same'), Fixtures::page(6, '/dest/')]);
        $this->assertSame([], Checks::orphanPage($source, $destination, [Fixtures::row('/r/', '/dest/')]));
    }

    #[Test]
    public function duplicate_url_flags_pages_sharing_a_normalised_url_once_per_group(): void
    {
        $found = Checks::duplicateUrl(Fixtures::site([
            Fixtures::page(1, '/a/'),
            Fixtures::page(2, '/A'),
            Fixtures::page(3, '/a'),
            Fixtures::page(4, '/b/'),
        ]));

        $this->assertCount(1, $found);
        $this->assertSame('duplicate_url', $found[0]->code);
        $this->assertSame(Finding::ERROR, $found[0]->severity);
        $this->assertSame('/a/', $found[0]->where);
        $this->assertSame('3 destination pages share this url (ids 1, 2, 3)', $found[0]->message);
        $this->assertSame([], Checks::duplicateUrl(Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/b/')])));
    }

    #[Test]
    public function summary_counts_pages_redirects_errors_warnings_and_findings_per_code(): void
    {
        $findings = [
            Fixtures::finding(Finding::ERROR, 'missing_page', '/a/'),
            Fixtures::finding(Finding::ERROR, 'missing_page', '/b/'),
            Fixtures::finding(Finding::WARNING, 'orphan_page', '/c/'),
        ];

        $summary = Summary::of(
            Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/b/')]),
            Fixtures::site([Fixtures::page(1, '/a/')]),
            [Fixtures::row('/b/', '/a/')],
            $findings,
        );

        $this->assertSame(2, $summary->sourcePages);
        $this->assertSame(1, $summary->destinationPages);
        $this->assertSame(1, $summary->redirects);
        $this->assertSame(2, $summary->errors);
        $this->assertSame(1, $summary->warnings);
        $this->assertSame(['missing_page' => 2, 'orphan_page' => 1], $summary->byCode);
    }

    #[Test]
    public function all_returns_nothing_for_a_consistent_site_and_combines_the_checks_otherwise(): void
    {
        $same = Fixtures::site([Fixtures::page(1, '/a/', 'T', '<p>hi</p>')]);
        $this->assertSame([], Checks::all($same, $same, []));

        $found = Checks::all(
            Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(2, '/b/')]),
            Fixtures::site([Fixtures::page(1, '/a/'), Fixtures::page(3, '/c/')]),
            [],
        );
        $codes = Fixtures::codes($found);
        sort($codes);
        $this->assertSame(['missing_page', 'orphan_page'], $codes);
    }
}
