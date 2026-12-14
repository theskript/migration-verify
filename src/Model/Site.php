<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Site
{
    /**
     * @param list<Page>  $pages
     * @param list<Media> $media
     */
    public function __construct(public array $pages, public array $media = [])
    {
    }
}
