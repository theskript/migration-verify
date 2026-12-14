<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Reader\WxrReader;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class WxrReaderTest extends TestCase
{
    #[Test]
    public function reads_the_sample_export(): void
    {
        $site = WxrReader::fromFile(Fixtures::sample('source.xml'));

        $this->assertCount(8, $site->pages);
        $this->assertCount(3, $site->media);
        $this->assertSame(['11', '12', '13', '14', '15', '16', '17', '18'], array_map(static fn ($p): string => $p->id, $site->pages));
    }

    #[Test]
    public function maps_the_item_fields_onto_a_page(): void
    {
        $xml = Fixtures::wxr(
            Fixtures::wxrItem('21', 'Seeds & Cuttings', 'https://alder.example/about/seeds/?preview=1', '<p>Hello</p>', 'post', 'publish', 'seeds'),
            Fixtures::wxrItem('22', 'No link', '', '<p>x</p>', 'page', 'publish', 'no-link'),
        );

        $site = WxrReader::parse($xml);

        $this->assertCount(2, $site->pages);
        $first = $site->pages[0];
        $this->assertSame('21', $first->id);
        $this->assertSame('/about/seeds/', $first->url);
        $this->assertSame('Seeds & Cuttings', $first->title);
        $this->assertSame('<p>Hello</p>', $first->body);
        $this->assertSame('2024-03-02', $first->updated);
        $this->assertSame('/no-link/', $site->pages[1]->url);
    }

    #[Test]
    public function reads_html_from_cdata_with_the_namespaces_declared(): void
    {
        $body = '<p>Tom & Jerry <b>said</b> 1 < 2</p>';
        $site = WxrReader::parse(Fixtures::wxr(Fixtures::wxrItem('31', 'T', 'https://alder.example/t/', $body)));

        $this->assertSame($body, $site->pages[0]->body);
    }

    #[Test]
    public function skips_unpublished_items_and_unsupported_post_types(): void
    {
        $xml = Fixtures::wxr(
            Fixtures::wxrItem('1', 'Kept', 'https://alder.example/kept/'),
            Fixtures::wxrItem('2', 'Draft', 'https://alder.example/draft/', '', 'page', 'draft'),
            Fixtures::wxrItem('3', 'Private', 'https://alder.example/private/', '', 'post', 'private'),
            Fixtures::wxrItem('4', 'Menu', 'https://alder.example/menu/', '', 'nav_menu_item'),
            Fixtures::wxrItem('5', 'Event', 'https://alder.example/event/', '', 'tribe_event'),
        );

        $this->assertSame(['1'], array_map(static fn ($p): string => $p->id, WxrReader::parse($xml)->pages));
    }

    #[Test]
    public function attachments_become_the_media_list_and_not_pages(): void
    {
        $attachment = '<item><title>a</title><link>https://alder.example/a/</link><wp:post_id>9</wp:post_id>'
            . '<wp:status>inherit</wp:status><wp:post_type>attachment</wp:post_type>'
            . '<wp:attachment_url>https://alder.example/wp-content/uploads/2024/01/a.jpg</wp:attachment_url></item>';
        $withoutUrl = '<item><title>b</title><wp:post_id>10</wp:post_id><wp:status>inherit</wp:status>'
            . '<wp:post_type>attachment</wp:post_type></item>';

        $site = WxrReader::parse(Fixtures::wxr($attachment, $withoutUrl));

        $this->assertSame([], $site->pages);
        $this->assertCount(1, $site->media);
        $this->assertSame('/wp-content/uploads/2024/01/a.jpg', $site->media[0]->path);
    }

    #[Test]
    public function images_are_the_img_sources_in_the_content_as_unique_paths(): void
    {
        $body = '<p><img src="https://alder.example/wp-content/uploads/a.jpg" alt="A">'
            . '<img alt="again" src=\'/wp-content/uploads/a.jpg\'><img src="/wp-content/uploads/b.jpg?w=2"></p>';

        $site = WxrReader::parse(Fixtures::wxr(Fixtures::wxrItem('41', 'T', 'https://alder.example/t/', $body)));

        $this->assertSame(['/wp-content/uploads/a.jpg', '/wp-content/uploads/b.jpg'], $site->pages[0]->images);
    }

    #[Test]
    #[DataProvider('invalidItems')]
    public function rejects_a_published_item_that_cannot_be_identified(string $item, string $pattern): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches($pattern);

        WxrReader::parse(Fixtures::wxr($item));
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidItems(): iterable
    {
        yield 'no post id' => [
            '<item><title>T</title><link>https://alder.example/t/</link><wp:status>publish</wp:status><wp:post_type>page</wp:post_type></item>',
            '/^source: item 1 needs a wp:post_id$/',
        ];
        yield 'no link and no slug' => [
            Fixtures::wxrItem('7', 'T', ''),
            '/^source: item 1 \(post 7\) needs a link or a wp:post_name$/',
        ];
    }

    #[Test]
    #[DataProvider('invalidDocuments')]
    public function rejects_documents_that_are_not_a_safe_wxr_file(string $xml, string $pattern): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches($pattern);

        WxrReader::parse($xml);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidDocuments(): iterable
    {
        yield 'empty file' => ['', '/^source: file is empty$/'];
        yield 'malformed xml' => ['<rss><channel><item></channel></rss>', '/^source: invalid XML \(line \d+: /'];
        yield 'undeclared namespace prefix' => [
            '<rss version="2.0"><channel><item><wp:post_id>1</wp:post_id></item></channel></rss>',
            '/^source: invalid XML /',
        ];
        yield 'not a wxr root' => ['<feed><entry/></feed>', '/^source: expected a WXR file/'];
        yield 'rss without a channel' => ['<rss version="2.0"></rss>', '/^source: expected a WXR file/'];
        yield 'internal entity declaration' => [
            '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY boom "boom">]><rss version="2.0"><channel><title>&boom;</title></channel></rss>',
            '/^source: DOCTYPE and entity declarations are not allowed$/',
        ];
        yield 'external entity declaration' => [
            '<?xml version="1.0"?><!DOCTYPE rss [<!ENTITY x SYSTEM "http://localhost.invalid/x">]><rss version="2.0"><channel><title>&x;</title></channel></rss>',
            '/^source: DOCTYPE and entity declarations are not allowed$/',
        ];
        yield 'doctype without entities' => [
            '<?xml version="1.0"?><!DOCTYPE rss><rss version="2.0"><channel></channel></rss>',
            '/^source: DOCTYPE and entity declarations are not allowed$/',
        ];
    }

    #[Test]
    public function a_missing_file_is_an_input_error(): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches('/^source: cannot read /');

        WxrReader::fromFile(Fixtures::root() . '/sample/does-not-exist.xml');
    }
}
