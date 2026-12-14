<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Reader;

use Alder\MigrationVerify\InputError;
use Alder\MigrationVerify\Model\Media;
use Alder\MigrationVerify\Model\Page;
use Alder\MigrationVerify\Model\Site;

final class DrupalJsonApiReader
{
    private const NODE_TYPES = ['node--article', 'node--page'];

    public static function fromFile(string $path, string $label = 'destination'): Site
    {
        return self::parse(Files::read($path, $label), $label);
    }

    public static function parse(string $json, string $label = 'destination'): Site
    {
        try {
            $document = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new InputError(sprintf('%s: invalid JSON (%s)', $label, $error->getMessage()), 0, $error);
        }
        if (!is_array($document) || !is_array($document['data'] ?? null) || !array_is_list($document['data'])) {
            throw new InputError($label . ': expected a JSON:API document with a "data" array');
        }
        $included = $document['included'] ?? [];
        if (!is_array($included) || !array_is_list($included)) {
            throw new InputError($label . ': "included" must be an array');
        }

        [$files, $media] = self::files($included);
        $pages = [];
        foreach ($document['data'] as $index => $resource) {
            $page = self::page($resource, $index, $files, $label);
            if ($page !== null) {
                $pages[] = $page;
            }
        }

        return new Site($pages, $media);
    }

    /**
     * @param array<int, mixed> $included
     *
     * @return array{0: array<string, string>, 1: list<Media>}
     */
    private static function files(array $included): array
    {
        $files = [];
        $media = [];
        foreach ($included as $item) {
            if (!is_array($item) || ($item['type'] ?? null) !== 'file--file') {
                continue;
            }
            $url = self::at($item, 'attributes', 'uri', 'url');
            if (!is_string($url) || trim($url) === '') {
                continue;
            }
            $url = trim($url);
            $media[] = new Media($url);
            if (is_string($item['id'] ?? null)) {
                $files[$item['id']] = $url;
            }
        }

        return [$files, $media];
    }

    /** @param array<string, string> $files */
    private static function page(mixed $resource, int $index, array $files, string $label): ?Page
    {
        $at = sprintf('data[%d]', $index);
        if (!is_array($resource)) {
            throw new InputError(sprintf('%s: %s is not an object', $label, $at));
        }
        if (!in_array($resource['type'] ?? null, self::NODE_TYPES, true)) {
            return null;
        }
        $attributes = $resource['attributes'] ?? null;
        if (!is_array($attributes)) {
            throw new InputError(sprintf('%s: %s needs an "attributes" object', $label, $at));
        }
        $status = $attributes['status'] ?? null;
        if (!is_bool($status)) {
            throw new InputError(sprintf('%s: %s needs a boolean attributes.status', $label, $at));
        }
        if (!$status) {
            return null;
        }

        $nid = $attributes['drupal_internal__nid'] ?? null;
        if (!is_int($nid) && !(is_string($nid) && trim($nid) !== '')) {
            throw new InputError(sprintf('%s: %s needs attributes.drupal_internal__nid', $label, $at));
        }
        $alias = self::at($attributes, 'path', 'alias');
        if (!is_string($alias) || trim($alias) === '') {
            throw new InputError(sprintf('%s: %s needs attributes.path.alias', $label, $at));
        }
        $title = $attributes['title'] ?? null;
        if (!is_string($title)) {
            throw new InputError(sprintf('%s: %s needs attributes.title', $label, $at));
        }
        $body = self::at($attributes, 'body', 'value');
        if ($body !== null && !is_string($body)) {
            throw new InputError(sprintf('%s: %s attributes.body.value must be a string', $label, $at));
        }
        $changed = $attributes['changed'] ?? null;

        return new Page(
            trim((string) $nid),
            trim($alias),
            $title,
            $body ?? '',
            self::images(self::at($resource, 'relationships', 'field_image', 'data'), $files),
            is_string($changed) && $changed !== '' ? substr($changed, 0, 10) : null,
        );
    }

    /**
     * @param array<string, string> $files
     *
     * @return list<string>
     */
    private static function images(mixed $data, array $files): array
    {
        if (!is_array($data)) {
            return [];
        }
        $references = array_key_exists('id', $data) ? [$data] : $data;
        $images = [];
        foreach ($references as $reference) {
            if (!is_array($reference) || ($reference['type'] ?? null) !== 'file--file' || !is_string($reference['id'] ?? null)) {
                continue;
            }
            $images[] = $files[$reference['id']] ?? 'unresolved:' . $reference['id'];
        }

        return array_values(array_unique($images));
    }

    private static function at(mixed $value, string ...$keys): mixed
    {
        foreach ($keys as $key) {
            if (!is_array($value) || !array_key_exists($key, $value)) {
                return null;
            }
            $value = $value[$key];
        }

        return $value;
    }
}
