<?php

declare(strict_types=1);

namespace Alder\MigrationVerify;

final class Normalize
{
    private const NAMED = [
        'amp' => '&',
        'lt' => '<',
        'gt' => '>',
        'quot' => '"',
        'apos' => "'",
        'nbsp' => ' ',
        '#39' => "'",
    ];

    private const BLOCK_TAG = '/<\/?(?:p|div|br|li|ul|ol|h[1-6]|tr|td|th|table|section|article|blockquote)\b[^>]*>/i';
    private const ANY_TAG = '/<[^>]*>/';
    private const HREF = '/<a\s(?:[^>]*?\s)?href\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i';
    private const IMG_SRC = '/<img\s(?:[^>]*?\s)?src\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i';

    public static function decodeEntities(string $text): string
    {
        return (string) preg_replace_callback(
            '/&(amp|lt|gt|quot|apos|nbsp|#39);/i',
            static fn (array $m): string => self::NAMED[strtolower($m[1])],
            $text,
        );
    }

    public static function text(?string $html): string
    {
        $stripped = (string) preg_replace(self::BLOCK_TAG, ' ', $html ?? '');
        $stripped = (string) preg_replace(self::ANY_TAG, '', $stripped);
        $collapsed = (string) preg_replace('/\s+/u', ' ', self::decodeEntities($stripped));

        return mb_strtolower(trim($collapsed));
    }

    public static function stripQueryAndHash(string $url): string
    {
        return (string) preg_replace('/[?#].*$/s', '', trim($url));
    }

    public static function url(string $url): string
    {
        $path = mb_strtolower(self::stripQueryAndHash($url));
        if (!str_starts_with($path, '/')) {
            $path = '/' . $path;
        }
        $trimmed = rtrim($path, '/');

        return $trimmed === '' ? '/' : $trimmed;
    }

    /** Path part of an absolute or protocol-relative URL; a site-relative value only loses its query and fragment. */
    public static function pathOf(string $url): string
    {
        $value = trim($url);
        if (preg_match('~^(?:[a-z][a-z0-9+.-]*:)?//~i', $value) === 1) {
            $path = parse_url($value, PHP_URL_PATH);

            return is_string($path) && $path !== '' ? $path : '/';
        }

        return self::stripQueryAndHash($value);
    }

    /** @return list<string> */
    public static function extractHrefs(?string $html): array
    {
        return self::attributeValues(self::HREF, $html ?? '');
    }

    /** @return list<string> */
    public static function extractImageSources(?string $html): array
    {
        return self::attributeValues(self::IMG_SRC, $html ?? '');
    }

    public static function isInternalHref(string $href): bool
    {
        return str_starts_with($href, '/') && !str_starts_with($href, '//');
    }

    /** @return list<string> */
    private static function attributeValues(string $pattern, string $html): array
    {
        preg_match_all($pattern, $html, $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
        $values = [];
        foreach ($matches as $match) {
            $values[] = trim(self::decodeEntities($match[1] ?? $match[2] ?? ''));
        }

        return $values;
    }
}
