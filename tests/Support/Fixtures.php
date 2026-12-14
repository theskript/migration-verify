<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Tests\Support;

use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Model\Media;
use Alder\MigrationVerify\Model\Page;
use Alder\MigrationVerify\Model\Redirect;
use Alder\MigrationVerify\Model\Site;

final class Fixtures
{
    public static function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function sample(string $name): string
    {
        return self::root() . '/sample/' . $name;
    }

    /** @param list<string> $images */
    public static function page(int|string $id, string $url, string $title = 'T', string $body = '', array $images = []): Page
    {
        return new Page((string) $id, $url, $title, $body, $images, '2024-01-01');
    }

    /**
     * @param list<Page>   $pages
     * @param list<string> $mediaPaths
     */
    public static function site(array $pages, array $mediaPaths = []): Site
    {
        return new Site($pages, array_map(static fn (string $path): Media => new Media($path), $mediaPaths));
    }

    public static function row(string $old, string $new, string $status = '301'): Redirect
    {
        return new Redirect($old, $new, $status);
    }

    public static function finding(string $severity, string $code, string $where, string $message = 'm'): Finding
    {
        return new Finding($code, $severity, $where, $message);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    public static function codes(array $findings): array
    {
        return array_map(static fn (Finding $f): string => $f->code, $findings);
    }

    /**
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    public static function wheres(array $findings): array
    {
        return array_map(static fn (Finding $f): string => $f->where, $findings);
    }

    public static function wxr(string ...$items): string
    {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<rss version="2.0" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/"'
            . ' xmlns:content="http://purl.org/rss/1.0/modules/content/"'
            . ' xmlns:dc="http://purl.org/dc/elements/1.1/"'
            . ' xmlns:wp="http://wordpress.org/export/1.2/">'
            . '<channel><title>Alder Garden Club</title>' . implode('', $items) . '</channel></rss>';
    }

    public static function wxrItem(
        string $id,
        string $title,
        string $link,
        string $body = '',
        string $type = 'page',
        string $status = 'publish',
        string $slug = '',
    ): string {
        return sprintf(
            '<item><title>%s</title><link>%s</link><content:encoded><![CDATA[%s]]></content:encoded>'
            . '<wp:post_id>%s</wp:post_id><wp:post_date>2024-03-02 10:15:00</wp:post_date>'
            . '<wp:post_name>%s</wp:post_name><wp:status>%s</wp:status><wp:post_type>%s</wp:post_type></item>',
            htmlspecialchars($title, ENT_XML1),
            htmlspecialchars($link, ENT_XML1),
            $body,
            $id,
            $slug,
            $status,
            $type,
        );
    }

    /**
     * @param array<string, mixed> $attributes merged over valid defaults
     *
     * @return array<string, mixed>
     */
    public static function node(int $nid, string $alias, array $attributes = [], string $type = 'node--page'): array
    {
        return [
            'type' => $type,
            'id' => sprintf('00000000-0000-4000-8000-%012d', $nid),
            'attributes' => array_merge([
                'drupal_internal__nid' => $nid,
                'title' => 'Title ' . $nid,
                'status' => true,
                'path' => ['alias' => $alias],
                'body' => ['value' => '<p>Body ' . $nid . '</p>'],
            ], $attributes),
        ];
    }

    /** @return array<string, mixed> */
    public static function file(string $id, string $url): array
    {
        return ['type' => 'file--file', 'id' => $id, 'attributes' => ['uri' => ['url' => $url]]];
    }

    /** @param array<string, mixed> $document */
    public static function json(array $document): string
    {
        return json_encode($document, JSON_THROW_ON_ERROR);
    }
}
