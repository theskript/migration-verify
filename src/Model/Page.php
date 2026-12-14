<?php

declare(strict_types=1);

namespace Alder\MigrationVerify\Model;

final readonly class Page
{
    /** @param list<string> $images */
    public function __construct(
        public string $id,
        public string $url,
        public string $title,
        public string $body,
        public array $images = [],
        public ?string $updated = null,
    ) {
    }
}
