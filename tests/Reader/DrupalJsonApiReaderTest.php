<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Reader\DrupalJsonApiReader;
use Alder\MigrationVerify\Tests\Support\Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class DrupalJsonApiReaderTest extends TestCase
{
    #[Test]
    public function reads_the_sample_export(): void
    {
        $site = DrupalJsonApiReader::fromFile(Fixtures::sample('destination.json'));

        $this->assertCount(8, $site->pages);
        $this->assertCount(3, $site->media);
        $this->assertSame(['11', '12', '13', '14', '15', '16', '17', '18'], array_map(static fn ($p): string => $p->id, $site->pages));
        $this->assertSame('/join', $site->pages[2]->url);
    }

    #[Test]
    public function maps_nid_alias_title_and_body_for_articles_and_pages(): void
    {
        $article = Fixtures::node(5, '/news/five', ['title' => 'Five', 'drupal_internal__nid' => '5', 'changed' => '2024-05-06T10:00:00+00:00'], 'node--article');
        $emptyBody = Fixtures::node(6, '/six', ['body' => null]);

        $site = DrupalJsonApiReader::parse(Fixtures::json(['data' => [$article, $emptyBody]]));

        $this->assertCount(2, $site->pages);
        $this->assertSame('5', $site->pages[0]->id);
        $this->assertSame('/news/five', $site->pages[0]->url);
        $this->assertSame('Five', $site->pages[0]->title);
        $this->assertSame('<p>Body 5</p>', $site->pages[0]->body);
        $this->assertSame('2024-05-06', $site->pages[0]->updated);
        $this->assertSame('', $site->pages[1]->body);
        $this->assertNull($site->pages[1]->updated);
    }

    #[Test]
    public function skips_unpublished_nodes_and_other_resource_types(): void
    {
        $unpublished = Fixtures::node(2, '/two', ['status' => false]);
        unset($unpublished['attributes']['path']);
        $document = ['data' => [
            Fixtures::node(1, '/one'),
            $unpublished,
            ['type' => 'taxonomy_term--tags', 'id' => 'x', 'attributes' => ['name' => 'Seeds']],
            Fixtures::node(4, '/four', [], 'node--event'),
        ]];

        $site = DrupalJsonApiReader::parse(Fixtures::json($document));

        $this->assertSame(['1'], array_map(static fn ($p): string => $p->id, $site->pages));
    }

    #[Test]
    public function resolves_field_image_against_included_files_for_a_list_a_single_object_and_null(): void
    {
        $withList = Fixtures::node(1, '/one');
        $withList['relationships'] = ['field_image' => ['data' => [['type' => 'file--file', 'id' => 'f1'], ['type' => 'file--file', 'id' => 'f2']]]];
        $withObject = Fixtures::node(2, '/two');
        $withObject['relationships'] = ['field_image' => ['data' => ['type' => 'file--file', 'id' => 'f2']]];
        $withNull = Fixtures::node(3, '/three');
        $withNull['relationships'] = ['field_image' => ['data' => null]];
        $without = Fixtures::node(4, '/four');

        $site = DrupalJsonApiReader::parse(Fixtures::json([
            'data' => [$withList, $withObject, $withNull, $without],
            'included' => [Fixtures::file('f1', '/files/a.jpg'), Fixtures::file('f2', '/files/b.jpg')],
        ]));

        $this->assertSame(['/files/a.jpg', '/files/b.jpg'], $site->pages[0]->images);
        $this->assertSame(['/files/b.jpg'], $site->pages[1]->images);
        $this->assertSame([], $site->pages[2]->images);
        $this->assertSame([], $site->pages[3]->images);
    }

    #[Test]
    public function keeps_a_reference_to_a_file_that_was_not_exported_as_unresolved(): void
    {
        $node = Fixtures::node(1, '/one');
        $node['relationships'] = ['field_image' => ['data' => [['type' => 'file--file', 'id' => 'gone']]]];

        $site = DrupalJsonApiReader::parse(Fixtures::json(['data' => [$node], 'included' => [Fixtures::file('f1', '/files/a.jpg')]]));

        $this->assertSame(['unresolved:gone'], $site->pages[0]->images);
    }

    #[Test]
    public function media_is_every_included_file_url_and_nothing_else(): void
    {
        $site = DrupalJsonApiReader::parse(Fixtures::json([
            'data' => [],
            'included' => [
                Fixtures::file('f1', ' /files/a.jpg '),
                Fixtures::file('f2', '/files/b.pdf'),
                ['type' => 'user--user', 'id' => 'u1', 'attributes' => ['name' => 'admin']],
                ['type' => 'file--file', 'id' => 'f3', 'attributes' => ['filename' => 'no-uri.jpg']],
            ],
        ]));

        $this->assertSame([], $site->pages);
        $this->assertSame(['/files/a.jpg', '/files/b.pdf'], array_map(static fn ($m): string => $m->path, $site->media));
    }

    #[Test]
    #[DataProvider('brokenNodes')]
    public function rejects_a_published_node_with_a_missing_attribute(callable $break, string $pattern): void
    {
        $node = $break(Fixtures::node(1, '/one'));

        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches($pattern);

        DrupalJsonApiReader::parse(Fixtures::json(['data' => [$node]]));
    }

    /** @return iterable<string, array{callable, string}> */
    public static function brokenNodes(): iterable
    {
        yield 'no attributes' => [
            static function (array $node): array {
                unset($node['attributes']);

                return $node;
            },
            '/^destination: data\[0\] needs an "attributes" object$/',
        ];
        yield 'no status' => [
            static function (array $node): array {
                unset($node['attributes']['status']);

                return $node;
            },
            '/needs a boolean attributes\.status$/',
        ];
        yield 'no nid' => [
            static function (array $node): array {
                unset($node['attributes']['drupal_internal__nid']);

                return $node;
            },
            '/needs attributes\.drupal_internal__nid$/',
        ];
        yield 'no alias' => [
            static function (array $node): array {
                unset($node['attributes']['path']);

                return $node;
            },
            '/needs attributes\.path\.alias$/',
        ];
        yield 'no title' => [
            static function (array $node): array {
                unset($node['attributes']['title']);

                return $node;
            },
            '/needs attributes\.title$/',
        ];
        yield 'body value is not a string' => [
            static function (array $node): array {
                $node['attributes']['body']['value'] = ['x'];

                return $node;
            },
            '/attributes\.body\.value must be a string$/',
        ];
    }

    #[Test]
    #[DataProvider('invalidDocuments')]
    public function rejects_documents_that_are_not_json_api(string $json, string $pattern): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches($pattern);

        DrupalJsonApiReader::parse($json);
    }

    /** @return iterable<string, array{string, string}> */
    public static function invalidDocuments(): iterable
    {
        yield 'invalid json' => ['{"data": [', '/^destination: invalid JSON \(/'];
        yield 'empty file' => ['', '/^destination: invalid JSON \(/'];
        yield 'top level list' => ['[]', '/^destination: expected a JSON:API document with a "data" array$/'];
        yield 'data is a single resource' => ['{"data": {"type": "node--page"}}', '/expected a JSON:API document/'];
        yield 'data is missing' => ['{"included": []}', '/expected a JSON:API document/'];
        yield 'included is not a list' => ['{"data": [], "included": {"a": 1}}', '/^destination: "included" must be an array$/'];
        yield 'resource is not an object' => ['{"data": ["x"]}', '/^destination: data\[0\] is not an object$/'];
    }

    #[Test]
    public function a_missing_file_is_an_input_error(): void
    {
        $this->expectException(InputError::class);
        $this->expectExceptionMessageMatches('/^destination: cannot read /');

        DrupalJsonApiReader::fromFile(Fixtures::root() . '/sample/does-not-exist.json');
    }
}
