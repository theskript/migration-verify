<?php

declare(strict_types=1);

namespace Alder\MigrationVerify;

use Alder\MigrationVerify\Model\Finding;
use Alder\MigrationVerify\Model\Page;
use Alder\MigrationVerify\Model\PagePair;
use Alder\MigrationVerify\Model\Redirect;
use Alder\MigrationVerify\Model\Site;

final class Checks
{
    public const CODES = [
        'missing_page',
        'content_changed',
        'redirect_missing',
        'redirect_target_missing',
        'redirect_chain',
        'redirect_loop',
        'redirect_status',
        'broken_internal_link',
        'image_missing',
        'orphan_page',
        'duplicate_url',
    ];

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function all(Site $source, Site $destination, array $redirects): array
    {
        return array_merge(
            self::missingPage($source, $destination, $redirects),
            self::contentChanged($source, $destination, $redirects),
            self::redirectMissing($source, $destination, $redirects),
            self::redirectTargetMissing($destination, $redirects),
            self::redirectChains($redirects),
            self::redirectStatus($redirects),
            self::brokenInternalLink($destination, $redirects),
            self::imageMissing($destination),
            self::orphanPage($source, $destination, $redirects),
            self::duplicateUrl($destination),
        );
    }

    /**
     * A source page maps to a destination page by id, then by url, then through its redirect.
     *
     * @param list<Redirect> $redirects
     *
     * @return list<PagePair>
     */
    public static function mapPages(Site $source, Site $destination, array $redirects): array
    {
        $byId = [];
        $byUrl = [];
        foreach ($destination->pages as $page) {
            $byId[$page->id] ??= $page;
            $byUrl[Normalize::url($page->url)] ??= $page;
        }
        $moved = self::redirectIndex($redirects);

        $pairs = [];
        foreach ($source->pages as $src) {
            $key = Normalize::url($src->url);
            $row = $moved[$key] ?? null;
            $dst = $byId[$src->id] ?? $byUrl[$key] ?? ($row === null ? null : ($byUrl[Normalize::url($row->new)] ?? null));
            $pairs[] = new PagePair($src, $dst);
        }

        return $pairs;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function missingPage(Site $source, Site $destination, array $redirects): array
    {
        $found = [];
        foreach (self::mapPages($source, $destination, $redirects) as $pair) {
            if ($pair->destination === null) {
                $found[] = new Finding(
                    'missing_page',
                    Finding::ERROR,
                    $pair->source->url,
                    'source page has no destination page and no redirect to one',
                );
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function contentChanged(Site $source, Site $destination, array $redirects): array
    {
        $found = [];
        foreach (self::mapPages($source, $destination, $redirects) as $pair) {
            if ($pair->destination === null) {
                continue;
            }
            foreach (['title', 'body'] as $field) {
                $a = Normalize::text($pair->source->{$field});
                $b = Normalize::text($pair->destination->{$field});
                if ($a !== $b) {
                    $found[] = new Finding(
                        'content_changed',
                        Finding::ERROR,
                        $pair->source->url,
                        self::diffHint($field, $a, $b),
                    );
                }
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function redirectMissing(Site $source, Site $destination, array $redirects): array
    {
        $moved = self::redirectIndex($redirects);
        $found = [];
        foreach (self::mapPages($source, $destination, $redirects) as $pair) {
            $dst = $pair->destination;
            if ($dst === null) {
                continue;
            }
            $key = Normalize::url($pair->source->url);
            if ($key !== Normalize::url($dst->url) && !isset($moved[$key])) {
                $found[] = new Finding(
                    'redirect_missing',
                    Finding::ERROR,
                    $pair->source->url,
                    sprintf('destination url %s differs from the source url but redirects.csv has no row for it', $dst->url),
                );
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function redirectTargetMissing(Site $destination, array $redirects): array
    {
        $urls = self::destinationUrls($destination);
        $moved = self::redirectIndex($redirects);
        $found = [];
        foreach ($redirects as $row) {
            $target = Normalize::url($row->new);
            if (!isset($urls[$target]) && !isset($moved[$target])) {
                $found[] = new Finding(
                    'redirect_target_missing',
                    Finding::ERROR,
                    $row->old,
                    sprintf('target %s is not a destination page', $row->new),
                );
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function redirectChains(array $redirects): array
    {
        $moved = self::redirectIndex($redirects);
        $found = [];
        foreach ($redirects as $row) {
            $seen = [Normalize::url($row->old) => true];
            $chain = [$row];
            $loop = false;
            $next = $moved[Normalize::url($row->new)] ?? null;
            while ($next !== null) {
                $key = Normalize::url($next->old);
                if (isset($seen[$key])) {
                    $loop = true;
                    break;
                }
                $seen[$key] = true;
                $chain[] = $next;
                $next = $moved[Normalize::url($next->new)] ?? null;
            }
            $route = implode(' -> ', [...array_map(static fn (Redirect $r): string => $r->old, $chain), $chain[array_key_last($chain)]->new]);
            if ($loop) {
                $found[] = new Finding('redirect_loop', Finding::ERROR, $row->old, 'loop: ' . $route);
            } elseif (count($chain) > 1) {
                $found[] = new Finding(
                    'redirect_chain',
                    Finding::WARNING,
                    $row->old,
                    sprintf('chain of %d redirects: %s', count($chain), $route),
                );
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function redirectStatus(array $redirects): array
    {
        $found = [];
        foreach ($redirects as $row) {
            $status = trim($row->status);
            if ($status === '301' || $status === '308') {
                continue;
            }
            if ($status === '302') {
                $found[] = new Finding('redirect_status', Finding::WARNING, $row->old, 'status 302 is temporary; expected 301');
            } else {
                $found[] = new Finding('redirect_status', Finding::ERROR, $row->old, sprintf('status %s is not 301 (or 308)', $status));
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function brokenInternalLink(Site $destination, array $redirects): array
    {
        $urls = self::destinationUrls($destination);
        $moved = self::redirectIndex($redirects);
        $media = self::mediaPaths($destination);
        $found = [];
        foreach ($destination->pages as $page) {
            $seen = [];
            foreach (Normalize::extractHrefs($page->body) as $href) {
                if (!Normalize::isInternalHref($href) || isset($seen[$href])) {
                    continue;
                }
                $seen[$href] = true;
                $path = Normalize::stripQueryAndHash($href);
                $key = Normalize::url($path);
                if (isset($urls[$key]) || isset($moved[$key]) || isset($media[$path])) {
                    continue;
                }
                $found[] = new Finding(
                    'broken_internal_link',
                    Finding::ERROR,
                    $page->url,
                    sprintf('link %s has no destination page, redirect or media file', $href),
                );
            }
        }

        return $found;
    }

    /** @return list<Finding> */
    public static function imageMissing(Site $destination): array
    {
        $media = self::mediaPaths($destination);
        $found = [];
        foreach ($destination->pages as $page) {
            foreach ($page->images as $image) {
                if (!isset($media[trim($image)])) {
                    $found[] = new Finding(
                        'image_missing',
                        Finding::ERROR,
                        $page->url,
                        sprintf('image %s is not in destination media', $image),
                    );
                }
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return list<Finding>
     */
    public static function orphanPage(Site $source, Site $destination, array $redirects): array
    {
        $mapped = [];
        foreach (self::mapPages($source, $destination, $redirects) as $pair) {
            if ($pair->destination !== null) {
                $mapped[spl_object_id($pair->destination)] = true;
            }
        }
        $found = [];
        foreach ($destination->pages as $page) {
            if (!isset($mapped[spl_object_id($page)])) {
                $found[] = new Finding(
                    'orphan_page',
                    Finding::WARNING,
                    $page->url,
                    sprintf('no source page maps to this destination page (id %s)', $page->id),
                );
            }
        }

        return $found;
    }

    /** @return list<Finding> */
    public static function duplicateUrl(Site $destination): array
    {
        $groups = [];
        foreach ($destination->pages as $page) {
            $groups[Normalize::url($page->url)][] = $page;
        }
        $found = [];
        foreach ($groups as $pages) {
            if (count($pages) > 1) {
                $found[] = new Finding(
                    'duplicate_url',
                    Finding::ERROR,
                    $pages[0]->url,
                    sprintf(
                        '%d destination pages share this url (ids %s)',
                        count($pages),
                        implode(', ', array_map(static fn (Page $p): string => $p->id, $pages)),
                    ),
                );
            }
        }

        return $found;
    }

    /**
     * @param list<Redirect> $redirects
     *
     * @return array<string, Redirect>
     */
    private static function redirectIndex(array $redirects): array
    {
        $index = [];
        foreach ($redirects as $row) {
            $index[Normalize::url($row->old)] ??= $row;
        }

        return $index;
    }

    /** @return array<string, true> */
    private static function destinationUrls(Site $destination): array
    {
        $urls = [];
        foreach ($destination->pages as $page) {
            $urls[Normalize::url($page->url)] = true;
        }

        return $urls;
    }

    /** @return array<string, true> */
    private static function mediaPaths(Site $destination): array
    {
        $paths = [];
        foreach ($destination->media as $item) {
            $paths[trim($item->path)] = true;
        }

        return $paths;
    }

    private static function diffHint(string $field, string $a, string $b): string
    {
        $x = $a === '' ? [] : explode(' ', $a);
        $y = $b === '' ? [] : explode(' ', $b);
        $i = 0;
        while ($i < count($x) && $i < count($y) && $x[$i] === $y[$i]) {
            $i++;
        }

        return sprintf(
            '%s differs at word %d (source %s, destination %s)',
            $field,
            $i + 1,
            Text::plural(count($x), 'word'),
            Text::plural(count($y), 'word'),
        );
    }
}
