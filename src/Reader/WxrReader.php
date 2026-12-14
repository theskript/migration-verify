<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Model\Media;
use Alder\MigrationVerify\Model\Page;
use Alder\MigrationVerify\Model\Site;
use Alder\MigrationVerify\Normalize;

final class WxrReader
{
    private const NAMESPACES = [
        'wp' => 'http://wordpress.org/export/1.2/',
        'content' => 'http://purl.org/rss/1.0/modules/content/',
        'excerpt' => 'http://wordpress.org/export/1.2/excerpt/',
        'dc' => 'http://purl.org/dc/elements/1.1/',
    ];

    public static function fromFile(string $path, string $label = 'source'): Site
    {
        return self::parse(Files::read($path, $label), $label);
    }

    public static function parse(string $xml, string $label = 'source'): Site
    {
        $doc = self::load($xml, $label);
        $xpath = new \DOMXPath($doc);
        foreach (self::NAMESPACES as $prefix => $uri) {
            $xpath->registerNamespace($prefix, $uri);
        }
        $items = $xpath->query('/rss/channel/item');
        if ($items === false || $doc->documentElement?->localName !== 'rss' || $xpath->query('/rss/channel')->length !== 1) {
            throw new InputError($label . ': expected a WXR file with an rss element and one channel');
        }

        $pages = [];
        $media = [];
        $position = 0;
        foreach ($items as $item) {
            $position++;
            $type = self::value($xpath, $item, 'wp:post_type');
            if ($type === 'attachment') {
                $url = self::value($xpath, $item, 'wp:attachment_url');
                if ($url !== '') {
                    $media[] = new Media(Normalize::pathOf($url));
                }
                continue;
            }
            if (($type !== 'post' && $type !== 'page') || self::value($xpath, $item, 'wp:status') !== 'publish') {
                continue;
            }

            $id = self::value($xpath, $item, 'wp:post_id');
            if ($id === '') {
                throw new InputError(sprintf('%s: item %d needs a wp:post_id', $label, $position));
            }
            $pages[] = self::page($xpath, $item, $id, $position, $label);
        }

        return new Site($pages, $media);
    }

    private static function page(\DOMXPath $xpath, \DOMNode $item, string $id, int $position, string $label): Page
    {
        $link = self::value($xpath, $item, 'link');
        $slug = self::value($xpath, $item, 'wp:post_name');
        if ($link !== '') {
            $url = Normalize::pathOf($link);
            if (!str_starts_with($url, '/')) {
                $url = '/' . $url;
            }
        } elseif ($slug !== '') {
            $url = '/' . $slug . '/';
        } else {
            throw new InputError(sprintf('%s: item %d (post %s) needs a link or a wp:post_name', $label, $position, $id));
        }

        $body = (string) $xpath->evaluate('string(content:encoded)', $item);
        $images = array_map(Normalize::pathOf(...), Normalize::extractImageSources($body));
        $date = self::value($xpath, $item, 'wp:post_date');

        return new Page(
            $id,
            $url,
            self::value($xpath, $item, 'title'),
            $body,
            array_values(array_unique($images)),
            $date === '' ? null : substr($date, 0, 10),
        );
    }

    private static function value(\DOMXPath $xpath, \DOMNode $item, string $expression): string
    {
        return trim((string) $xpath->evaluate('string(' . $expression . ')', $item));
    }

    private static function load(string $xml, string $label): \DOMDocument
    {
        if (trim($xml) === '') {
            throw new InputError($label . ': file is empty');
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        try {
            $doc = new \DOMDocument();
            $loaded = $doc->loadXML($xml, LIBXML_NONET);
            $errors = libxml_get_errors();
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        foreach ($errors as $error) {
            if ($error->level >= LIBXML_ERR_ERROR) {
                throw new InputError(sprintf('%s: invalid XML (line %d: %s)', $label, $error->line, trim($error->message)));
            }
        }
        if ($loaded === false) {
            throw new InputError($label . ': invalid XML');
        }
        if ($doc->doctype !== null) {
            throw new InputError($label . ': DOCTYPE and entity declarations are not allowed');
        }

        return $doc;
    }
}
