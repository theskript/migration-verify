<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests;

use Alder\MigrationVerify\Normalize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class NormalizeTest extends TestCase
{
    #[Test]
    public function decodes_the_supported_entities_once_and_leaves_others_alone(): void
    {
        $this->assertSame(
            'a & b <c> "d" it\'s e \'f\'',
            Normalize::decodeEntities('a &amp; b &lt;c&gt; &quot;d&quot; it&#39;s&nbsp;e &APOS;f&apos;'),
        );
        $this->assertSame('&copy; 2024', Normalize::decodeEntities('&copy; 2024'));
        $this->assertSame('&lt;', Normalize::decodeEntities('&amp;lt;'));
    }

    #[Test]
    public function text_strips_tags_decodes_entities_collapses_whitespace_and_lowercases(): void
    {
        $this->assertSame(
            'hello world & friends',
            Normalize::text("<p>Hello&nbsp;  <strong>WORLD</strong> &amp;\n friends</p>"),
        );
        $this->assertSame('a b', Normalize::text('<p>a</p><p>b</p>'));
        $this->assertSame('one two', Normalize::text('<ul><li>one</li><li>two</li></ul>'));
        $this->assertSame('abc', Normalize::text('a<b>b</b>c'));
        $this->assertSame('', Normalize::text(''));
        $this->assertSame('', Normalize::text(null));
    }

    #[Test]
    public function url_ignores_trailing_slash_case_query_and_fragment(): void
    {
        $this->assertSame('/about/team', Normalize::url('/About/Team/'));
        $this->assertSame('/about/team', Normalize::url('/about/team?x=1#top'));
        $this->assertSame('/', Normalize::url('/'));
        $this->assertSame('/', Normalize::url(''));
        $this->assertSame('/about', Normalize::url(' about '));
    }

    #[Test]
    public function hrefs_are_read_from_quoted_attributes_and_only_site_root_paths_are_internal(): void
    {
        $html = '<a href="/a/">1</a> <a class="x" href=\'/b/?p=1&amp;q=2\'>2</a> <a data-href="/no/">3</a> <a name="z">4</a>';
        $this->assertSame(['/a/', '/b/?p=1&q=2'], Normalize::extractHrefs($html));
        $this->assertSame([], Normalize::extractHrefs(null));
        $this->assertTrue(Normalize::isInternalHref('/a/'));
        $this->assertFalse(Normalize::isInternalHref('//cdn.example.org/x'));
        $this->assertFalse(Normalize::isInternalHref('https://example.org/'));
        $this->assertFalse(Normalize::isInternalHref('#top'));
        $this->assertFalse(Normalize::isInternalHref('mailto:club@example.org'));
    }

    #[Test]
    #[DataProvider('imagePaths')]
    public function image_sources_are_read_and_reduced_to_paths(string $source, string $expected): void
    {
        $found = Normalize::extractImageSources('<p><img alt="x" src="' . $source . '"></p>');
        $this->assertCount(1, $found);
        $this->assertSame($expected, Normalize::pathOf($found[0]));
    }

    /** @return iterable<string, array{string, string}> */
    public static function imagePaths(): iterable
    {
        yield 'absolute url' => ['https://alder.example/wp-content/uploads/a.jpg', '/wp-content/uploads/a.jpg'];
        yield 'protocol relative' => ['//cdn.alder.example/a.jpg', '/a.jpg'];
        yield 'site relative with query' => ['/wp-content/uploads/a.jpg?ver=2', '/wp-content/uploads/a.jpg'];
        yield 'host only' => ['https://alder.example', '/'];
    }
}
